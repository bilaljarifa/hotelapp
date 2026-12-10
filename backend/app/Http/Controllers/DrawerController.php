<?php

namespace App\Http\Controllers;

use App\Services\FolioService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DrawerController extends Controller
{
    private function unclosedCash(int $hotel, string $date)
    {
        $start = CarbonImmutable::parse($date, 'Africa/Casablanca')->startOfDay();
        return DB::table('folio_entries')->where('hotel_id', $hotel)->where('payment_method', 'cash')
            ->whereIn('kind', ['deposit', 'payment'])->whereNull('drawer_closing_id')
            ->where('posted_at', '>=', $start->utc())->where('posted_at', '<', $start->addDay()->utc());
    }

    public function index(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        return DB::transaction(function () use ($hotel, $date) {
            $closings = DB::table('drawer_closings as d')->join('users as u', 'u.id', '=', 'd.staff_id')
                ->where('d.hotel_id', $hotel)->where('business_date', $date)->orderByDesc('d.id')
                ->get(['d.id', 'opening_centimes', 'cash_centimes', 'counted_centimes', 'closed_at', 'u.name as staff']);
            return response()->json(['closings' => $closings, 'cash_centimes' => (int) $this->unclosedCash($hotel, $date)->sum('unit_centimes')])
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function store(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'opening' => ['required', 'decimal:0,2', 'between:0,99999999.99'],
            'counted' => ['required', 'decimal:0,2', 'between:0,99999999.99'],
            'expected_cash' => ['required', 'integer', 'min:0'],
            'previous_id' => ['present', 'nullable', 'integer'],
            'request_id' => ['required', 'uuid'],
        ]);
        DB::transaction(function () use ($hotel, $input, $request) {
            DB::table('hotels')->where('id', $hotel)->lockForUpdate()->firstOrFail();
            $closings = DB::table('drawer_closings')->where('hotel_id', $hotel);
            $opening = FolioService::centimes($input['opening']);
            $counted = FolioService::centimes($input['counted']);
            $prior = (clone $closings)->where('request_id', $input['request_id'])->first();
            if ($prior) {
                abort_if($prior->opening_centimes != $opening || $prior->counted_centimes != $counted
                    || $prior->business_date !== $input['date'] || $prior->staff_id != $request->user()->id, 409, 'This closing has already been recorded.');
                return;
            }
            $last = (clone $closings)->where('business_date', $input['date'])->max('id');
            $receipts = $this->unclosedCash($hotel, $input['date'])->lockForUpdate()->get(['id', 'unit_centimes']);
            $cash = (int) $receipts->sum('unit_centimes');
            abort_if($last != $input['previous_id'] || $cash != $input['expected_cash'], 409, 'Cash activity changed. Refresh the drawer before closing.');
            $id = DB::table('drawer_closings')->insertGetId(['hotel_id' => $hotel, 'request_id' => $input['request_id'],
                'business_date' => $input['date'], 'staff_id' => $request->user()->id, 'opening_centimes' => $opening,
                'cash_centimes' => $cash, 'counted_centimes' => $counted, 'closed_at' => now()]);
            DB::table('folio_entries')->whereIntegerInRaw('id', $receipts->pluck('id'))->update(['drawer_closing_id' => $id]);
        }, 3);
        return response()->noContent();
    }
}
