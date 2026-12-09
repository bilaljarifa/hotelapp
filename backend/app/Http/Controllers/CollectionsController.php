<?php

namespace App\Http\Controllers;

use App\Services\FolioService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CollectionsController extends Controller
{
    public function receipt(Request $request, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $receipt = DB::table('folio_entries as e')->where('e.hotel_id', $hotel)->where('e.id', $id)
            ->whereIn('e.kind', ['deposit', 'payment'])
            ->join('hotels as h', 'h.id', '=', 'e.hotel_id')
            ->join('reservations as r', 'r.id', '=', 'e.reservation_id')
            ->join('guests as g', 'g.id', '=', 'r.guest_id')
            ->join('users as staff', 'staff.id', '=', 'e.posted_by')
            ->leftJoin('invoices as i', 'i.reservation_id', '=', 'r.id')
            ->firstOrFail(['e.id', 'e.reservation_id', 'e.kind', 'e.unit_centimes', 'e.payment_method', 'e.posted_at',
                'h.name as property', 'g.name as guest', 'staff.name as staff', 'i.invoice_number']);
        $amount = FolioService::mad($receipt->unit_centimes);
        $localDate = CarbonImmutable::parse($receipt->posted_at, 'UTC')->setTimezone('Africa/Casablanca')->format('d/m/Y H:i');
        return response()->view('receipt', compact('receipt', 'amount', 'localDate'))->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'], 'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $start = CarbonImmutable::parse($input['date'], 'Africa/Casablanca')->startOfDay();
        $report = DB::transaction(function () use ($hotel, $start) {
            $receipts = DB::table('folio_entries as e')->where('e.hotel_id', $hotel)->whereIn('e.kind', ['deposit', 'payment'])
                ->where('e.posted_at', '>=', $start->utc())->where('e.posted_at', '<', $start->addDay()->utc());
            $sums = (clone $receipts)->groupBy('payment_method')->selectRaw('payment_method, SUM(unit_centimes) AS collected')->pluck('collected', 'payment_method');
            $byMethod = [];
            foreach (['cash', 'card', 'transfer'] as $method) {
                $byMethod[$method] = FolioService::mad((int) ($sums[$method] ?? 0));
            }
            $rows = $receipts->join('users as staff', 'staff.id', '=', 'e.posted_by')
                ->orderByDesc('e.posted_at')->orderByDesc('e.id')
                ->paginate(25, ['e.id', 'reservation_id', 'kind', 'payment_method', 'unit_centimes', 'posted_at', 'staff.name as staff']);
            $rows->through(function ($row) {
                $row->amount_mad = FolioService::mad($row->unit_centimes);
                $row->local_time = CarbonImmutable::parse($row->posted_at, 'UTC')->setTimezone('Africa/Casablanca')->format('H:i');
                unset($row->unit_centimes);
                return $row;
            });
            return ['date' => $start->toDateString(), 'by_method' => $byMethod, 'total_mad' => FolioService::mad((int) $sums->sum()), 'receipts' => $rows];
        });
        return response()->json($report)->header('Cache-Control', 'private, no-store');
    }
}
