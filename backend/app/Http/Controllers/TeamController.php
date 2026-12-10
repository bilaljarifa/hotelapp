<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    private const ASSIGNABLE = ['receptionist', 'housekeeping'];

    public function index(Request $request)
    {
        $hotel = $request->user()->managementHotelId();
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $members = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')
            ->where('users.hotel_id', $hotel)->whereIn('roles.code', ['hotel_manager', ...self::ASSIGNABLE])
            ->orderBy('users.name')->orderBy('users.id')
            ->paginate(20, ['users.id', 'users.name', 'users.email', 'roles.code as role']);
        return response()->json($members)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $hotel = $request->user()->managementHotelId();
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
            'role' => ['required', Rule::in(self::ASSIGNABLE)], 'hotel_id' => ['prohibited'], 'role_id' => ['prohibited'],
        ]);
        if (in_array(strtolower($input['email']), User::DEMO_EMAILS, true)) {
            throw ValidationException::withMessages(['email' => 'This email is reserved for a local demo account.']);
        }
        if (strlen($input['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a password of at most 72 bytes.']);
        }
        $member = new User(['name' => $input['name'], 'email' => strtolower($input['email']), 'password' => $input['password']]);
        $member->hotel_id = $hotel;
        $member->role_id = DB::table('roles')->where('code', $input['role'])->firstOrFail()->id;
        try {
            $member->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email is unavailable.']);
        }
        return response()->json($member->only(['id', 'name', 'email']) + ['role' => $input['role']], 201);
    }

    public function update(Request $request, int $id)
    {
        $hotel = $request->user()->managementHotelId();
        $input = $request->validate(['role' => ['required', Rule::in(self::ASSIGNABLE)], 'hotel_id' => ['prohibited'], 'role_id' => ['prohibited']]);
        DB::transaction(function () use ($hotel, $id, $input) {
            $member = User::where('hotel_id', $hotel)->lockForUpdate()->findOrFail($id);
            $roles = DB::table('roles')->whereIn('code', self::ASSIGNABLE)->pluck('id', 'code');
            abort_unless($roles->contains($member->role_id), 403, 'Only reception and housekeeping assignments can be changed here.');
            $member->role_id = $roles[$input['role']];
            $member->save();
            if ($input['role'] !== 'housekeeping') {
                DB::table('rooms')->where(['hotel_id' => $hotel, 'cleaner_id' => $id])
                    ->update(['cleaner_id' => null, 'cleaning_started_at' => null]);
            }
        }, 3);
        return response()->noContent();
    }
}
