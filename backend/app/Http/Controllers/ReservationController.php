<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\StayService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    private function dates(): array
    {
        return [
            'arrival' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'hotel_id' => ['prohibited'],
        ];
    }

    public function available(Request $request, BookingService $bookings)
    {
        $hotel = $request->user()->receptionHotelId();
        $dates = $request->validate($this->dates());
        return response()->json($bookings->availability($hotel, $dates['arrival'], $dates['departure']));
    }

    public function index(Request $request)
    {
        $hotel = $request->user()->receptionHotelId();
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(Reservation::STATUSES)],
        ]);
        $reservations = Reservation::query()->from('reservations as r')->join('guests as g', 'g.id', '=', 'r.guest_id')
            ->join('rooms', 'rooms.id', '=', 'r.room_id')->where('r.hotel_id', $hotel)
            ->when($request->filled('status'), fn ($query) => $query->where('r.status', $request->input('status')))
            ->orderByDesc('r.id')->paginate(10, ['r.id', 'g.name as guest', 'rooms.number as room', 'r.arrival', 'r.departure', 'r.total_centimes', 'r.status', 'r.checked_in_at', 'r.checked_out_at']);
        return response()->json($reservations)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, BookingService $bookings)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate($this->dates() + ['guest_id' => ['required', 'integer'], 'room_id' => ['required', 'integer']]);
        return response()->json($bookings->book($hotel, $input['guest_id'], $input['room_id'], $input['arrival'], $input['departure']), 201);
    }

    public function transition(Request $request, StayService $stays, int $id)
    {
        $stays->transition($request->user()->receptionHotelId(), $id, $request->route('target'));
        return response()->noContent();
    }
}
