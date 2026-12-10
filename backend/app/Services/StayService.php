<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

class StayService
{
    public function __construct(private FolioService $folios) {}

    public function transition(int $hotel, int $id, string $target): void
    {
        DB::transaction(function () use ($hotel, $id, $target) {
            $reservation = DB::table('reservations')->where(['hotel_id' => $hotel, 'id' => $id]);
            $roomId = (clone $reservation)->firstOrFail(['room_id'])->room_id;
            // All assignment and readiness changes serialize on the same room before the stay.
            $rooms = DB::table('rooms')->where(['hotel_id' => $hotel, 'id' => $roomId]);
            $room = (clone $rooms)->lockForUpdate()->firstOrFail();
            $stay = (clone $reservation)->lockForUpdate()->firstOrFail();
            abort_if($stay->room_id != $roomId, 409, 'The guest changed rooms. Reopen this reservation.');
            if ($stay->status === $target) {
                return;
            }
            $expected = $target === 'checked_out' ? 'checked_in' : 'confirmed';
            abort_if($stay->status !== $expected, 409, 'This action is unavailable for the current reservation status.');
            $now = now();
            $today = $now->copy()->timezone('Africa/Casablanca')->toDateString();
            $changes = ['status' => $target, 'updated_at' => $now];
            switch ($target) {
                case 'checked_in':
                    abort_if($today < $stay->arrival || $today >= $stay->departure, 409, 'Check-in must fall within the reserved stay.');
                    abort_if($room->status !== 'available', 409, 'The room must be clean and available for check-in.');
                    $changes['checked_in_at'] = $now;
                    $rooms->update(['status' => 'occupied']);
                    break;
                case 'checked_out':
                    abort_if($room->status !== 'occupied', 409, 'The room is no longer occupied.');
                    $changes['checked_out_at'] = $now;
                    $rooms->update(['status' => 'cleaning_needed']);
                    $this->issueInvoice($stay, $room->number);
                    break;
                case 'no_show':
                    abort_if($today < $stay->arrival, 409, 'A future arrival cannot be marked as a no-show.');
                    // A confirmed booking holds dates. Releasing it preserves another stay or housekeeping hold.
                    break;
                case 'cancelled':
                    break;
                default:
                    throw new \LogicException('Unknown stay transition.');
            }
            $reservation->update($changes);
        }, 3);
    }

    public function setRoomStatus(int $hotel, int $id, string $status, ?string $expectedStatus = null): void
    {
        DB::transaction(function () use ($hotel, $id, $status, $expectedStatus) {
            $rooms = \App\Models\Room::where(['hotel_id' => $hotel, 'id' => $id]);
            $room = (clone $rooms)->lockForUpdate()->firstOrFail();
            if ($room->status === $status) {
                return;
            }
            abort_if($expectedStatus !== null && $room->status !== $expectedStatus, 409, 'The room status has changed. Refresh the list.');
            abort_if($room->status === 'occupied', 409, 'Check out the current stay before changing room readiness.');
            $rooms->update(['status' => $status, 'cleaner_id' => null, 'cleaning_started_at' => null]);
        }, 3);
    }

    public function recordKey(int $hotel, int $id, int $staff, string $state, ?int $expected): void
    {
        DB::transaction(function () use ($hotel, $id, $staff, $state, $expected) {
            $stay = DB::table('reservations')->where(['hotel_id' => $hotel, 'id' => $id])->lockForUpdate()->firstOrFail();
            $latest = DB::table('reservation_key_events')->where('reservation_id', $id)->orderByDesc('id')->lockForUpdate()->first();
            if ($latest?->state === $state) {
                return;
            }
            abort_if($latest?->id !== $expected, 409, 'The key record changed. Reopen the reservation to see its current holder.');
            if ($state === 'issued') {
                abort_unless($stay->status === 'checked_in', 409, 'Check in the guest before issuing the key.');
            } else {
                abort_unless($latest?->state === 'issued', 409, 'There is no recorded key to return.');
            }
            DB::table('reservation_key_events')->insert(['reservation_id' => $id, 'staff_id' => $staff,
                'state' => $state, 'recorded_at' => now()]);
        }, 3);
    }

    private function issueInvoice(object $stay, string $room): void
    {
        $quote = $this->folios->quote($stay, $room, locking: true);
        $paid = $quote['balance_mad'] === '0.00';
        $lastReceipt = collect($quote['receipts'])->last();
        Invoice::firstOrCreate(['hotel_id' => $stay->hotel_id, 'reservation_id' => $stay->id], [
            'invoice_number' => sprintf('HF-%d-%08d', $stay->hotel_id, $stay->id),
            'items' => $quote['items'], 'subtotal_mad' => $quote['subtotal_mad'],
            'tax_mad' => $quote['tax_mad'], 'total_mad' => $quote['total_mad'],
            'payment_status' => $paid ? 'paid' : 'unpaid', 'payment_method' => $paid ? ($lastReceipt['payment_method'] ?? null) : null,
            'issued_at' => now(),
        ]);
    }
}
