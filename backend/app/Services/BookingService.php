<?php

namespace App\Services;

use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    private function overlapping(int $hotel, string $arrival, string $departure): Builder
    {
        return DB::table('reservations')->where('reservations.hotel_id', $hotel)->whereIn('reservations.status', ['confirmed', 'checked_in'])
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

    private function availableRooms(int $hotel, string $arrival, string $departure): Builder
    {
        return $this->bookableRooms($hotel, $arrival)
            ->whereNotIn('rooms.id', $this->overlapping($hotel, $arrival, $departure)->select('room_id'));
    }

    public function availability(int $hotel, string $arrival, string $departure)
    {
        return $this->availableRooms($hotel, $arrival, $departure)->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->orderBy('number')->get(['rooms.id', 'number', 'rooms.room_type_id', 'rooms.status', 'room_types.name as type', 'rate_centimes']);
    }

    public function calendar(int $hotel, CarbonImmutable $start): array
    {
        return DB::transaction(function () use ($hotel, $start) {
            $end = $start->addWeek();
            $stays = Reservation::deskRecords($hotel)->whereIn('r.status', ['confirmed', 'checked_in'])
                ->where('r.arrival', '<', $end->toDateString())->where('r.departure', '>', $start->toDateString())
                ->orderBy('r.arrival')->get();
            $events = Reservation::deskRecords($hotel)->where(function ($query) use ($start, $end) {
                $query->where(function ($due) use ($start, $end) {
                    $due->where('r.status', 'checked_in')->where('r.departure', '<', $end->toDateString());
                    if (! $start->isToday()) {
                        $due->where('r.departure', '>=', $start->toDateString());
                    }
                })->orWhere(function ($missed) use ($start, $end) {
                    $missed->where('r.status', 'no_show')->where('r.arrival', '>=', $start->toDateString())
                        ->where('r.arrival', '<', $end->toDateString());
                });
            })->orderBy('rooms.number')->get();
            $days = [];
            for ($day = $start; $day < $end; $day = $day->addDay()) {
                $date = $day->toDateString();
                $days[] = ['date' => $date, 'available' => $this->availableRooms($hotel, $date, $day->addDay()->toDateString())->pluck('rooms.id')];
            }
            return compact('stays', 'days', 'events');
        });
    }

    public function extend(int $hotel, int $id, string $expected, string $departure): void
    {
        DB::transaction(function () use ($hotel, $id, $expected, $departure) {
            $reservation = DB::table('reservations')->where(['id' => $id, 'hotel_id' => $hotel]);
            $roomId = (clone $reservation)->firstOrFail(['room_id'])->room_id;
            $room = DB::table('rooms')->where(['id' => $roomId, 'hotel_id' => $hotel])->lockForUpdate()->firstOrFail();
            $stay = (clone $reservation)->lockForUpdate()->firstOrFail();
            abort_if($stay->room_id != $roomId, 409, 'The guest changed rooms. Reopen this reservation.');
            abort_unless(in_array($stay->status, ['confirmed', 'checked_in'], true), 409, 'Only an active reservation can be extended.');
            if ($stay->departure === $departure) {
                return;
            }
            abort_if($stay->departure !== $expected, 409, 'The departure date changed. Reopen this reservation before extending it.');
            abort_if(in_array($room->status, ['maintenance', 'out_of_service'], true), 409, 'This room is out of service.');
            $guest = DB::table('guests')->where(['id' => $stay->guest_id, 'hotel_id' => $hotel])->lockForUpdate()->firstOrFail();
            abort_if($guest->is_blacklisted, 422, 'Booking blocked for this guest: '.$guest->blacklist_reason);
            $overlap = $this->overlapping($hotel, $expected, $departure)->where('room_id', $roomId)
                ->where('id', '!=', $id)->lockForUpdate()->first();
            abort_if($overlap, 409, 'Another reservation holds this room during the extra nights.');
            $nights = (int) CarbonImmutable::parse($stay->arrival, 'UTC')->diffInDays(CarbonImmutable::parse($departure, 'UTC'));
            $reservation->update(['departure' => $departure, 'total_centimes' => $nights * $stay->nightly_centimes, 'updated_at' => now()]);
        }, 3);
    }

    public function move(int $hotel, int $id, int $from, int $to, string $releasedStatus, int $staff): void
    {
        DB::transaction(function () use ($hotel, $id, $from, $to, $releasedStatus, $staff) {
            $rooms = DB::table('rooms')->where('hotel_id', $hotel);
            $locked = (clone $rooms)->whereIn('id', [$from, $to])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($locked->has($to) && $locked->has($from), 404);
            $reservation = DB::table('reservations')->where(['hotel_id' => $hotel, 'id' => $id]);
            $stay = (clone $reservation)->lockForUpdate()->firstOrFail();
            $today = now('Africa/Casablanca')->toDateString();
            abort_unless($stay->status === 'checked_in' && $stay->room_id == $from && $stay->departure > $today,
                409, 'Reopen the current in-house stay to change its room.');
            abort_unless($locked[$from]->status === 'occupied' && $locked[$to]->status === 'available', 409, 'The destination must be clean and available.');
            $rate = DB::table('room_types')->where('id', $locked[$to]->room_type_id)->lockForUpdate()->value('rate_centimes');
            abort_if($rate != $stay->nightly_centimes, 409, 'Choose a room at the booked nightly rate.');
            $conflict = $this->overlapping($hotel, $today, $stay->departure)->where('room_id', $to)->lockForUpdate()->first();
            abort_if($conflict, 409, 'Another reservation holds this room during the stay.');
            $key = DB::table('reservation_key_events')->where('reservation_id', $id)->orderByDesc('id')->lockForUpdate()->first();
            abort_if($key?->state === 'issued', 409, 'Record the return of the old room key before moving the guest.');
            (clone $rooms)->where('id', $from)->update(['status' => $releasedStatus, 'cleaner_id' => null, 'cleaning_started_at' => null]);
            (clone $rooms)->where('id', $to)->update(['status' => 'occupied']);
            $reservation->update(['room_id' => $to, 'updated_at' => now()]);
            DB::table('room_moves')->insert(['reservation_id' => $id, 'from_room' => $from, 'to_room' => $to,
                'staff_id' => $staff, 'moved_at' => now()]);
        }, 3);
    }

    public function book(int $hotel, int $guestId, int $roomId, string $arrival, string $departure, array $details = []): array
    {
        return DB::transaction(function () use ($hotel, $guestId, $roomId, $arrival, $departure, $details) {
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
            ] + $details);
            return ['id' => $id, 'total_centimes' => $total, 'status' => 'confirmed'];
        }, 3);
    }
}
