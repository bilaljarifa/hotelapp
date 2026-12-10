<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerReportController extends Controller
{
    public function __invoke(Request $request)
    {
        $hotel = $request->user()->managementHotelId();
        $zone = 'Africa/Casablanca';
        $today = CarbonImmutable::now($zone)->startOfDay();
        $dates = $request->validate(['start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start', 'before_or_equal:'.$today->toDateString()]]);
        $start = CarbonImmutable::parse($dates['start'], $zone);
        $end = CarbonImmutable::parse($dates['end'], $zone)->addDay();
        return DB::transaction(function () use ($hotel, $zone, $today, $start, $end) {
            $stays = DB::table('reservations')->where('hotel_id', $hotel);
            $actual = (clone $stays)->whereIn('status', ['checked_in', 'checked_out'])
                ->where('checked_in_at', '<', $end->utc())
                ->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>=', $start->utc()))
                ->get(['checked_in_at', 'checked_out_at']);
            $occupied = 0;
            foreach ($actual as $stay) {
                $first = CarbonImmutable::parse($stay->checked_in_at, 'UTC')->setTimezone($zone)->startOfDay()->max($start);
                $last = $stay->checked_out_at ? CarbonImmutable::parse($stay->checked_out_at, 'UTC')->setTimezone($zone)->startOfDay() : $today->addDay();
                if ($first < $last->min($end)) {
                    $occupied += (int) $first->diffInDays($last->min($end));
                }
            }
            $capacity = DB::table('rooms')->where('hotel_id', $hotel)->count() * (int) $start->diffInDays($end);
            $revenue = DB::table('invoices as i')->join('reservations as r', 'r.id', '=', 'i.reservation_id')
                ->where('i.hotel_id', $hotel)->where('i.payment_status', '!=', 'void')
                ->where('i.issued_at', '>=', $start->utc())->where('i.issued_at', '<', $end->utc())->sum('r.total_centimes');
            $sources = (clone $stays)->where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc())
                ->selectRaw("COALESCE(NULLIF(booking_source, ''), 'Unspecified') as source, COUNT(*) as bookings")
                ->groupBy('source')->orderByDesc('bookings')->orderBy('source')->get();
            return response()->json(['occupied_nights' => $occupied, 'inventory_nights' => $capacity,
                'room_revenue_centimes' => (int) $revenue, 'sources' => $sources])->header('Cache-Control', 'private, no-store');
        });
    }
}
