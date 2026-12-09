<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HandoverController extends Controller
{
    public function index(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $request->validate(['status' => ['sometimes', 'in:open,handled'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $notes = DB::table('handover_notes as n')->where('n.hotel_id', $hotel)
            ->join('users as author', 'author.id', '=', 'n.posted_by')
            ->leftJoin('users as handler', 'handler.id', '=', 'n.handled_by')
            ->leftJoin('reservations as r', 'r.id', '=', 'n.reservation_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'r.room_id')
            ->leftJoin('guests', 'guests.id', '=', 'r.guest_id');
        if ($request->input('status') === 'handled') {
            $notes->whereNotNull('n.handled_at')->orderByDesc('n.handled_at');
        } else {
            $notes->whereNull('n.handled_at');
        }
        $page = $notes->orderByDesc('n.id')->paginate(15, ['n.id', 'n.message', 'n.reservation_id',
            'guests.name as guest', 'rooms.number as room', 'author.name as author', 'n.posted_at',
            'handler.name as handler', 'n.handled_at']);
        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'reservation_id' => ['nullable', 'integer', Rule::exists('reservations', 'id')->where('hotel_id', $hotel)],
        ], ['reservation_id.exists' => 'Enter a reservation number from your hotel.']);
        $id = DB::table('handover_notes')->insertGetId([
            'hotel_id' => $hotel, 'reservation_id' => $input['reservation_id'] ?? null,
            'message' => $input['message'], 'posted_by' => $request->user()->id, 'posted_at' => now(),
        ]);
        return response()->json(['id' => $id], 201);
    }

    public function handle(Request $request, int $id)
    {
        $note = DB::table('handover_notes')->where('hotel_id', $request->user()->receptionHotelId())->where('id', $id);
        $updated = (clone $note)->whereNull('handled_at')->update(['handled_at' => now(), 'handled_by' => $request->user()->id]);
        abort_unless($updated || $note->exists(), 404);
        return response()->noContent();
    }
}
