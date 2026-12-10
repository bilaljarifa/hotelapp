<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\BookingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('local')) {
            DB::table('hotels')->insertOrIgnore(['slug' => 'amande', 'name' => 'Town Hotel Kenitra', 'city' => 'Kenitra']);
            $hotel = DB::table('hotels')->where('slug', 'amande')->value('id');
            foreach ([
                ['reception@example.test', 'Lina Amari', 'receptionist', 'HotelFlow-Demo-204'],
                ['manager@example.test', 'Salma Idrissi', 'hotel_manager', 'HotelFlow-Manager-Demo-204'],
            ] as [$email, $name, $role, $password]) {
                $staff = User::firstOrNew(['email' => $email]);
                if (! $staff->exists) {
                    $staff->forceFill([
                        'name' => $name, 'password' => $password, 'hotel_id' => $hotel,
                        'role_id' => DB::table('roles')->where('code', $role)->value('id'),
                    ])->save();
                }
            }
            foreach (['Single' => 48000, 'Double' => 65000, 'Suite' => 110000] as $name => $rate) {
                DB::table('room_types')->insertOrIgnore(['hotel_id' => $hotel, 'name' => $name, 'rate_centimes' => $rate]);
            }
            $types = DB::table('room_types')->where('hotel_id', $hotel)->pluck('id', 'name');
            foreach ([
                ['101', 'Single', 'available'], ['102', 'Double', 'available'], ['103', 'Single', 'cleaning_needed'],
                ['201', 'Double', 'available'], ['202', 'Suite', 'available'], ['203', 'Suite', 'out_of_service'],
            ] as [$number, $type, $status]) {
                DB::table('rooms')->insertOrIgnore(['hotel_id' => $hotel, 'number' => $number, 'room_type_id' => $types[$type], 'status' => $status]);
            }
            foreach ([['Nora Atlas', '101', 0], ['Elias Safi', '201', 1]] as [$name, $number, $offset]) {
                $email = strtolower(str_replace(' ', '.', $name)).'@example.test';
                $guest = DB::table('guests')->where(['hotel_id' => $hotel, 'email' => $email])->value('id');
                if ($guest) {
                    continue;
                }
                DB::transaction(function () use ($hotel, $name, $email, $number, $offset) {
                    $guest = DB::table('guests')->insertGetId([
                        'hotel_id' => $hotel, 'name' => $name, 'email' => $email, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $start = now('Africa/Casablanca')->addDays($offset);
                    $arrival = $start->toDateString();
                    $departure = $start->addDays(2)->toDateString();
                    $bookings = app(BookingService::class);
                    $room = $bookings->availability($hotel, $arrival, $departure)->firstWhere('number', $number);
                    if ($room) {
                        $bookings->book($hotel, $guest, $room->id, $arrival, $departure);
                    }
                });
            }
        }
    }
}
