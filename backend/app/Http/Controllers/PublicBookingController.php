<?php

namespace App\Http\Controllers;

use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicBookingController extends Controller
{
    private function dates(): array
    {
        return ['arrival' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Casablanca')->toDateString()],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival']];
    }

    public function search(Request $request, BookingService $bookings)
    {
        $dates = $request->validate($this->dates());
        $hotel = DB::table('hotels')->where('slug', 'amande')->firstOrFail();
        $types = $bookings->availability($hotel->id, $dates['arrival'], $dates['departure'])->unique('room_type_id')->values()
            ->map(fn ($room) => ['id' => $room->room_type_id, 'name' => $room->type, 'nightly_centimes' => $room->rate_centimes]);
        return response()->json($types)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, BookingService $bookings)
    {
        $input = $request->validate($this->dates() + [
            'room_type_id' => ['required', 'integer'], 'nightly_centimes' => ['required', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:254'],
            'phone' => ['required', 'string', 'max:40'], 'adults' => ['required', 'integer', 'between:1,999'],
            'children' => ['required', 'integer', 'between:0,999'], 'request_id' => ['required', 'uuid'],
        ]);
        $booking = DB::transaction(function () use ($input, $bookings) {
            $hotel = DB::table('hotels')->where('slug', 'amande')->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $previous = DB::table('reservations')->where(['hotel_id' => $hotel->id, 'web_request_id' => $input['request_id']])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->web_request_hash, $hash), 409, 'Start a new search for these booking details.');
                return ['id' => $previous->id, 'total_centimes' => $previous->total_centimes];
            }
            $room = $bookings->availability($hotel->id, $input['arrival'], $input['departure'])->firstWhere('room_type_id', $input['room_type_id']);
            abort_unless($room, 409, 'This room type is sold out for your dates. Search again.');
            $blocked = DB::table('guests')->where('hotel_id', $hotel->id)->where('is_blacklisted', true)
                ->where(fn ($q) => $q->where('name', $input['name'])->orWhere('email', $input['email']))->exists();
            abort_if($blocked, 422, 'Please contact reception to complete your reservation.');
            $guest = DB::table('guests')->insertGetId(['hotel_id' => $hotel->id, 'name' => $input['name'],
                'email' => $input['email'], 'created_at' => now(), 'updated_at' => now()]);
            $booking = $bookings->book($hotel->id, $guest, $room->id, $input['arrival'], $input['departure'], [
                'booking_source' => 'Direct', 'contact_phone' => $input['phone'], 'adults' => $input['adults'],
                'children' => $input['children'], 'web_request_id' => $input['request_id'], 'web_request_hash' => $hash,
            ]);
            $nights = (new \DateTimeImmutable($input['arrival']))->diff(new \DateTimeImmutable($input['departure']))->days;
            abort_if($booking['total_centimes'] != $input['nightly_centimes'] * $nights, 409, 'The rate changed. Search again to review the price.');
            return ['id' => $booking['id'], 'total_centimes' => $booking['total_centimes']];
        }, 3);
        return response()->json($booking, 201)->header('Cache-Control', 'no-store');
    }
}
