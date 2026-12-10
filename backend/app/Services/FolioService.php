<?php

namespace App\Services;

use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FolioService
{
    public static function mad(int $centimes): string
    {
        return sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100);
    }

    public static function centimes(string $mad): int
    {
        [$whole, $fraction] = array_pad(explode('.', $mad), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function entries(int $hotel, int $id)
    {
        return DB::table('folio_entries')->where(['hotel_id' => $hotel, 'reservation_id' => $id]);
    }

    public function quote(object $stay, string $room, bool $locking = false): array
    {
        $query = $this->entries($stay->hotel_id, $stay->id)->orderBy('id');
        $entries = ($locking ? $query->lockForUpdate() : $query)->get();
        $subtotal = (int) $stay->total_centimes;
        $items = $this->roomLines($stay, $room);
        foreach ($entries->where('kind', 'charge') as $entry) {
            $amount = $entry->quantity * $entry->unit_centimes;
            $subtotal += $amount;
            $items[] = [
                'description' => $entry->description, 'posted_at' => $entry->posted_at,
                'quantity' => $entry->quantity, 'unit_mad' => self::mad($entry->unit_centimes), 'amount_mad' => self::mad($amount),
            ];
        }
        $rate = DB::table('hotels')->where('id', $stay->hotel_id)->value('tax_basis_points');
        $tax = intdiv($subtotal, 10000) * $rate + intdiv(($subtotal % 10000) * $rate + 5000, 10000);
        $receipts = $entries->where('kind', '!=', 'charge');
        $paid = (int) $receipts->sum('unit_centimes');
        return [
            'items' => $items, 'subtotal_mad' => self::mad($subtotal), 'tax_mad' => self::mad($tax),
            'total_mad' => self::mad($subtotal + $tax), 'paid_mad' => self::mad($paid),
            'balance_mad' => self::mad($subtotal + $tax - $paid),
            'deposit_available_mad' => self::mad($subtotal - $paid), 'receipts' => $this->receiptLines($receipts),
        ];
    }

    private function roomLines(object $stay, string $currentRoom): array
    {
        $moves = DB::table('room_moves as m')->join('rooms as r', 'r.id', '=', 'm.from_room')
            ->where('m.reservation_id', $stay->id)->orderBy('m.id')->get(['r.number', 'm.moved_at']);
        $periods = [];
        foreach ($moves as $move) {
            $date = CarbonImmutable::parse($move->moved_at, 'UTC')->setTimezone('Africa/Casablanca')->toDateString();
            $periods[] = [$move->number, $date];
        }
        $periods[] = [$currentRoom, $stay->departure];
        $start = $stay->arrival;
        $lines = [];
        foreach ($periods as [$number, $end]) {
            if ($end > $start) {
                $nights = (int) CarbonImmutable::parse($start, 'UTC')->diffInDays(CarbonImmutable::parse($end, 'UTC'));
                $lines[] = ['description' => 'Room '.$number, 'arrival' => $start, 'departure' => $end,
                    'quantity' => $nights, 'unit_mad' => self::mad($stay->nightly_centimes),
                    'amount_mad' => self::mad($nights * $stay->nightly_centimes)];
            }
            $start = $end;
        }
        return $lines;
    }

    public function postEntry(int $hotel, int $id, int $staff, string $key, array $entry): void
    {
        DB::transaction(function () use ($hotel, $id, $staff, $key, $entry) {
            $stay = DB::table('reservations')->where(['hotel_id' => $hotel, 'id' => $id])->lockForUpdate()->firstOrFail();
            if ($this->alreadyPosted($hotel, $id, $key, $entry)) {
                return;
            }
            $advance = $stay->status === 'confirmed' && $entry['kind'] === 'deposit';
            abort_unless($advance || $stay->status === 'checked_in', 409, 'Only active stays can receive deposits. Check in the guest before posting charges.');
            if ($entry['kind'] === 'deposit') {
                $room = DB::table('rooms')->where('id', $stay->room_id)->value('number');
                $quote = $this->quote($stay, $room);
                abort_if($entry['unit_centimes'] > self::centimes($quote['deposit_available_mad']), 422, 'The deposit exceeds the unpaid pre-tax charges.');
            }
            $this->insert($hotel, $id, $staff, $key, $entry);
        }, 3);
    }

    public function settlement(Invoice $invoice): array
    {
        $entries = $this->entries($invoice->hotel_id, $invoice->reservation_id)
            ->whereIn('kind', ['deposit', 'payment'])->orderBy('id')->get();
        return $this->invoiceAmounts($invoice, (int) $entries->sum('unit_centimes')) + ['receipts' => $this->receiptLines($entries)];
    }

    public function invoiceAmounts(Invoice $invoice, int $receivedCentimes): array
    {
        // Legacy paid invoices predate individual receipt records.
        $total = self::centimes($invoice->total_mad);
        $paid = $invoice->payment_status === 'paid' ? $total : $receivedCentimes;
        return [
            'paid_mad' => self::mad($paid), 'balance_mad' => self::mad($invoice->payment_status === 'void' ? 0 : $total - $paid),
        ];
    }

    public function pay(int $hotel, int $invoiceId, int $staff, string $method, ?int $amount, ?string $key): void
    {
        DB::transaction(function () use ($hotel, $invoiceId, $staff, $method, $amount, $key) {
            $invoice = Invoice::where(['hotel_id' => $hotel, 'id' => $invoiceId])->lockForUpdate()->firstOrFail();
            $entry = ['kind' => 'payment', 'payment_method' => $method, 'unit_centimes' => $amount];
            if ($key && $this->alreadyPosted($hotel, $invoice->reservation_id, $key, $entry)) {
                return;
            }
            if ($amount === null && $invoice->payment_status === 'paid' && $invoice->payment_method === $method) {
                return;
            }
            abort_unless($invoice->payment_status === 'unpaid', 409, 'Only an open invoice can accept payment.');
            $balance = self::centimes($this->settlement($invoice)['balance_mad']);
            $entry['unit_centimes'] = $amount ?? $balance;
            abort_if($entry['unit_centimes'] > $balance, 422, 'The payment exceeds the outstanding balance.');
            $this->insert($hotel, $invoice->reservation_id, $staff, $key ?? (string) Str::uuid(), $entry);
            if ($entry['unit_centimes'] === $balance) {
                $invoice->update(['payment_status' => 'paid', 'payment_method' => $method]);
            }
        }, 3);
    }

    private function receiptLines(Collection $entries): array
    {
        return $entries->map(fn ($entry) => [
            'id' => $entry->id, 'kind' => $entry->kind, 'amount_mad' => self::mad($entry->unit_centimes),
            'payment_method' => $entry->payment_method, 'posted_at' => $entry->posted_at,
        ])->values()->all();
    }

    private function alreadyPosted(int $hotel, int $id, string $key, array $entry): bool
    {
        $posted = $this->entries($hotel, $id)->where('request_id', $key)->first();
        if (! $posted) {
            return false;
        }
        foreach ($entry as $field => $value) {
            abort_if((string) $posted->$field !== (string) $value, 409, 'This receipt key has already been used for a different entry.');
        }
        return true;
    }

    private function insert(int $hotel, int $id, int $staff, string $key, array $entry): void
    {
        DB::table('folio_entries')->insert($entry + [
            'hotel_id' => $hotel, 'reservation_id' => $id, 'request_id' => $key, 'posted_by' => $staff, 'posted_at' => now(),
        ]);
    }
}
