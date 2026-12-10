<?php

namespace App\Http\Controllers;

use App\Models\Guest;
use App\Models\Room;
use App\Services\StayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReceptionController extends Controller
{
    public function desk(Request $request): JsonResponse
    {
        $hotelId = $request->user()->receptionHotelId();
        $hotel = DB::table('hotels')->where('id', $hotelId)->first(['name', 'city']);
        $rooms = $this->rooms($hotelId);
        $today = now('Africa/Casablanca')->toDateString();
        $stays = DB::table('reservations')->where('reservations.hotel_id', $hotelId)
            ->join('guests', 'guests.id', '=', 'reservations.guest_id')->join('rooms', 'rooms.id', '=', 'reservations.room_id')
            ->select('reservations.id', 'guests.name as guest', 'rooms.number as room', 'arrival', 'arrival_time', 'departure')
            ->orderBy('arrival')->orderByRaw('CASE WHEN arrival_time IS NULL THEN 1 ELSE 0 END')->orderBy('arrival_time')->orderBy('reservations.id');
        $confirmed = (clone $stays)->where('reservations.status', 'confirmed');
        $todayArrivals = (clone $confirmed)->where('arrival', $today)->get();
        $todayDepartures = (clone $stays)->where('reservations.status', 'checked_in')->where('departure', $today)->get();
        $upcoming = $confirmed->where('arrival', '>=', $today)->limit(5)->get();
        $arrivals = $todayArrivals->count();
        $departures = $todayDepartures->count();
        $openHandovers = DB::table('handover_notes')->where('hotel_id', $hotelId)->whereNull('handled_at')->count();
        return response()->json(compact('hotel', 'rooms', 'today', 'arrivals', 'departures', 'upcoming', 'todayArrivals', 'todayDepartures', 'openHandovers'))->header('Cache-Control', 'private, no-store');
    }

    public function setRoomStatus(Request $request, StayService $stays, int $id)
    {
        $hotel = $request->user()->roomOperationsHotelId();
        $input = $request->validate([
            'status' => ['required', 'in:available,cleaning_needed,out_of_service'],
            'expected_status' => ['sometimes', 'in:available,cleaning_needed,out_of_service'], 'hotel_id' => ['prohibited'],
        ]);
        $stays->setRoomStatus($hotel, $id, $input['status'], $input['expected_status'] ?? null);
        return response()->noContent();
    }

    public function roomBoard(Request $request): JsonResponse
    {
        return response()->json($this->rooms($request->user()->roomOperationsHotelId()))->header('Cache-Control', 'private, no-store');
    }

    private function rooms(int $hotelId)
    {
        $next = DB::table('reservations')->whereColumn('room_id', 'rooms.id')->where('status', 'confirmed')
            ->where('arrival', '>=', now('Africa/Casablanca')->toDateString())->orderBy('arrival')
            ->orderByRaw('CASE WHEN arrival_time IS NULL THEN 1 ELSE 0 END')->orderBy('arrival_time')->orderBy('id')->limit(1);
        return Room::query()->join('room_types', 'rooms.room_type_id', '=', 'room_types.id')
            ->leftJoin('users as cleaner', 'cleaner.id', '=', 'rooms.cleaner_id')
            ->where('rooms.hotel_id', $hotelId)->orderBy('number')
            ->select(['rooms.id', 'number', 'status', 'room_types.name as type', 'rate_centimes',
                'rooms.cleaner_id', 'cleaner.name as cleaner', 'cleaning_started_at'])
            ->addSelect(['next_arrival' => (clone $next)->select('arrival'), 'next_time' => (clone $next)->select('arrival_time')])->get();
    }

    public function guests(Request $request): JsonResponse
    {
        $hotelId = $request->user()->receptionHotelId();
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:120']]);
        $guests = Guest::where('hotel_id', $hotelId)
            ->when($request->filled('search'), fn ($query) => $query->where('name', 'like', '%'.$request->input('search').'%'))
            ->orderByDesc('id')
            ->paginate(10, ['id', 'name', 'email', 'is_blacklisted', 'blacklist_reason', 'blacklisted_at']);

        return response()->json($guests)->header('Cache-Control', 'private, no-store');
    }

    public function register(Request $request): JsonResponse
    {
        $hotelId = $request->user()->receptionHotelId();
        $guest = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'hotel_id' => ['prohibited'],
        ]);
        $id = DB::table('guests')->insertGetId([
            'hotel_id' => $hotelId, 'name' => $guest['name'], 'email' => $guest['email'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['id' => $id, 'name' => $guest['name'], 'email' => $guest['email'] ?? null], 201)
            ->header('Cache-Control', 'private, no-store');
    }
}
