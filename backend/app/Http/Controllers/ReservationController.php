<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\StayService;
use Carbon\CarbonImmutable;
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
        $reservations = Reservation::deskRecords($hotel)
            ->when($request->filled('status'), fn ($query) => $query->where('r.status', $request->input('status')))
            ->orderByDesc('r.id')->paginate(10);
        return response()->json($reservations)->header('Cache-Control', 'private, no-store');
    }

    public function calendar(Request $request, BookingService $bookings)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'start' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'hotel_id' => ['prohibited'],
        ]);
        $week = $bookings->calendar($hotel, CarbonImmutable::parse($input['start'], 'Africa/Casablanca'));
        return response()->json($week)->header('Cache-Control', 'private, no-store');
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

    public function extend(Request $request, BookingService $bookings, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'expected_departure' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:expected_departure', 'after:'.now('Africa/Casablanca')->toDateString()],
        ]);
        $bookings->extend($hotel, $id, $input['expected_departure'], $input['departure']);
        return response()->noContent();
    }

    public function key(Request $request, StayService $stays, int $id)
    {
        $hotel = $request->user()->receptionHotelId();
        $input = $request->validate([
            'state' => ['required', Rule::in(['issued', 'returned'])],
            'expected_event' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $stays->recordKey($hotel, $id, $request->user()->id, $input['state'], $input['expected_event']);
        return response()->noContent();
    }
}
