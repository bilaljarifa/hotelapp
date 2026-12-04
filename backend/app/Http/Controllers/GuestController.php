<?php

namespace App\Http\Controllers;

use App\Services\FolioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuestController extends Controller
{
    public function blacklist(Request $request, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'is_blacklisted' => ['required', 'boolean'],
            'blacklist_reason' => ['required_if:is_blacklisted,true,1', 'nullable', 'string', 'max:255'],
            'hotel_id' => ['prohibited'],
        ]);
        $flag = $request->boolean('is_blacklisted');
        DB::transaction(function () use ($hotel, $id, $flag, $input) {
            $guests = DB::table('guests')->where(['hotel_id' => $hotel, 'id' => $id]);
            $guest = (clone $guests)->lockForUpdate()->firstOrFail();
            $guests->update([
                'is_blacklisted' => $flag, 'blacklist_reason' => $flag ? $input['blacklist_reason'] : null,
                'blacklisted_at' => $flag ? ($guest->blacklisted_at ?? now()) : null, 'updated_at' => now(),
            ]);
        }, 3);
        return response()->noContent();
    }

    public function history(Request $request, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        DB::table('guests')->where(['hotel_id' => $hotel, 'id' => $id])->firstOrFail(['id']);
        $stays = DB::table('reservations as r')->join('rooms', 'rooms.id', '=', 'r.room_id')
            ->leftJoin('invoices as i', 'i.reservation_id', '=', 'r.id')
            ->where(['r.hotel_id' => $hotel, 'r.guest_id' => $id, 'r.status' => 'checked_out']);
        $receipts = DB::table('folio_entries')->where('hotel_id', $hotel)->whereIn('kind', ['deposit', 'payment'])
            ->groupBy('reservation_id')->selectRaw('reservation_id, SUM(unit_centimes) AS collected');
        $spent = (clone $stays)->leftJoinSub($receipts, 'receipts', 'receipts.reservation_id', '=', 'r.id')
            ->selectRaw("SUM(CASE i.payment_status WHEN 'paid' THEN ROUND(i.total_mad * 100) WHEN 'unpaid' THEN receipts.collected ELSE 0 END) AS spent")
            ->value('spent');
        return response()->json([
            'total_spent_mad' => FolioService::mad((int) $spent),
            'stays' => $stays->orderByDesc('r.checked_out_at')->orderByDesc('r.id')
                ->paginate(10, ['r.id', 'rooms.number as room', 'arrival', 'departure', 'r.checked_out_at', 'i.total_mad', 'i.payment_status']),
        ])->header('Cache-Control', 'private, no-store');
    }
}
