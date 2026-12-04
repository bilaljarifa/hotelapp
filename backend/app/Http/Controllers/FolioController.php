<?php

namespace App\Http\Controllers;

use App\Services\FolioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FolioController extends Controller
{
    public function show(Request $request, FolioService $folios, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $quote = DB::transaction(function () use ($hotel, $id, $folios) {
            $stay = DB::table('reservations as r')->join('rooms', 'rooms.id', '=', 'r.room_id')
                ->where(['r.id' => $id, 'r.hotel_id' => $hotel])->firstOrFail(['r.*', 'rooms.number']);
            abort_unless($stay->status === 'checked_in', 409, 'Open the invoice for a completed stay.');
            return $folios->quote($stay, $stay->number);
        });
        return response()->json($quote)->header('Cache-Control', 'private, no-store');
    }

    public function charge(Request $request, FolioService $folios, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'request_id' => ['required', 'uuid'], 'description' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'between:1,999'], 'unit_mad' => ['required', 'decimal:0,2', 'between:0.01,99999999.99'],
        ]);
        $folios->postEntry($hotel, $id, $request->user()->id, $input['request_id'], [
            'kind' => 'charge', 'description' => $input['description'], 'quantity' => (int) $input['quantity'],
            'unit_centimes' => $folios::centimes($input['unit_mad']),
        ]);
        return response()->noContent();
    }

    public function deposit(Request $request, FolioService $folios, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'request_id' => ['required', 'uuid'], 'payment_method' => ['required', 'in:cash,card,transfer'],
            'amount_mad' => ['required', 'decimal:0,2', 'between:0.01,99999999.99'],
        ]);
        $folios->postEntry($hotel, $id, $request->user()->id, $input['request_id'], [
            'kind' => 'deposit', 'payment_method' => $input['payment_method'], 'unit_centimes' => $folios::centimes($input['amount_mad']),
        ]);
        return response()->noContent();
    }
}
