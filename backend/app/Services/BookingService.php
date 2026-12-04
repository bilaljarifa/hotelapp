<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    private function overlapping(int $hotel, string $arrival, string $departure): Builder
    {
        return DB::table('reservations')->where('hotel_id', $hotel)->whereIn('status', ['confirmed', 'checked_in'])
            ->where('arrival', '<', $departure)->where('departure', '>', $arrival);
    }

    private function bookableRooms(int $hotel, string $arrival): Builder
    {
        return DB::table('rooms')->where('rooms.hotel_id', $hotel)->where(function (Builder $query) use ($arrival) {
            $query->where('rooms.status', 'available');
            if ($arrival > now('Africa/Casablanca')->toDateString()) {
                $query->orWhereIn('rooms.status', ['cleaning_needed', 'cleaning']);
            }
            $query->orWhere(function (Builder $occupied) use ($arrival) {
                $occupied->where('rooms.status', 'occupied')->whereExists(function (Builder $stay) use ($arrival) {
                    $stay->selectRaw('1')->from('reservations')->whereColumn('room_id', 'rooms.id')
                        ->whereColumn('reservations.hotel_id', 'rooms.hotel_id')->where('status', 'checked_in')
                        ->where('departure', '<=', $arrival);
                });
            });
        });
    }

    public function availability(int $hotel, string $arrival, string $departure)
    {
        return $this->bookableRooms($hotel, $arrival)->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->whereNotIn('rooms.id', $this->overlapping($hotel, $arrival, $departure)->select('room_id'))
            ->orderBy('number')->get(['rooms.id', 'number', 'room_types.name as type', 'rate_centimes']);
    }

    public function book(int $hotel, int $guestId, int $roomId, string $arrival, string $departure): array
    {
        return DB::transaction(function () use ($hotel, $guestId, $roomId, $arrival, $departure) {
            $room = DB::table('rooms')->where('hotel_id', $hotel)->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($room, 404);
            $guest = DB::table('guests')->where(['hotel_id' => $hotel, 'id' => $guestId])->lockForUpdate()->firstOrFail();
            if ($guest->is_blacklisted) {
                throw ValidationException::withMessages(['guest_id' => 'Booking blocked for this guest: '.$guest->blacklist_reason]);
            }
            $conflict = $this->overlapping($hotel, $arrival, $departure)->where('room_id', $roomId)->lockForUpdate()->first();
            abort_if($conflict || ! $this->bookableRooms($hotel, $arrival)->where('rooms.id', $roomId)->exists(), 409, 'This room is no longer available for these dates.');
            $rate = DB::table('room_types')->where('id', $room->room_type_id)->value('rate_centimes');
            $nights = (int) CarbonImmutable::parse($arrival, 'UTC')->diffInDays(CarbonImmutable::parse($departure, 'UTC'));
            $total = $rate * $nights;
            $id = DB::table('reservations')->insertGetId([
                'hotel_id' => $hotel, 'guest_id' => $guestId, 'room_id' => $roomId,
                'arrival' => $arrival, 'departure' => $departure, 'status' => 'confirmed',
                'nightly_centimes' => $rate, 'total_centimes' => $total, 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['id' => $id, 'total_centimes' => $total, 'status' => 'confirmed'];
        }, 3);
    }
}
