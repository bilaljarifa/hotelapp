<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HousekeepingController extends Controller
{
    private function cleaners(int $hotel)
    {
        return DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')
            ->where('users.hotel_id', $hotel)->where('roles.code', 'housekeeping');
    }

    public function staff(Request $request)
    {
        return response()->json($this->cleaners($request->user()->roomOperationsHotelId())
            ->orderBy('users.name')->get(['users.id', 'users.name']))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        $hotel = $request->user()->roomOperationsHotelId();
        $input = $request->validate(['cleaner_id' => ['present', 'nullable', 'integer'],
            'previous_cleaner' => ['present', 'nullable', 'integer'], 'start' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($hotel, $input, $id) {
            $query = DB::table('rooms')->where(['id' => $id, 'hotel_id' => $hotel]);
            $room = (clone $query)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($room->status, ['cleaning_needed', 'cleaning'], true), 409, 'This room is no longer awaiting cleaning.');
            abort_if($room->cleaner_id != $input['previous_cleaner'], 409, 'The assignment changed. Refresh the room list.');
            if ($input['cleaner_id'] !== null) {
                abort_unless($this->cleaners($hotel)->where('users.id', $input['cleaner_id'])->lockForUpdate()->first(), 422, 'Choose a housekeeping team member.');
            }
            $started = $room->cleaner_id == $input['cleaner_id'] ? $room->cleaning_started_at : null;
            if ($input['start'] ?? false) {
                abort_if($input['cleaner_id'] === null, 422, 'Assign a cleaner before starting.');
                $started ??= now();
            }
            $query->update(['cleaner_id' => $input['cleaner_id'], 'cleaning_started_at' => $started]);
        }, 3);
        return response()->noContent();
    }
}
