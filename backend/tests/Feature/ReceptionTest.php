<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->hotel = DB::table('hotels')->insertGetId(['name' => 'Amande', 'city' => 'Marrakech', 'slug' => 'amande']);
    $this->other = DB::table('hotels')->insertGetId(['name' => 'Safran', 'city' => 'Rabat', 'slug' => 'safran']);
    $this->staff = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'receptionist')->value('id')]);
});

it('only shows rooms and guests owned by the signed-in hotel', function () {
    foreach ([$this->hotel, $this->other] as $hotel) {
        $type = DB::table('room_types')->insertGetId(['hotel_id' => $hotel, 'name' => 'Double', 'rate_centimes' => 65000]);
        DB::table('rooms')->insert(['hotel_id' => $hotel, 'number' => '101', 'status' => 'available', 'room_type_id' => $type]);
    }
    DB::table('guests')->insert(['hotel_id' => $this->other, 'name' => 'Other hotel guest']);
    $this->actingAs($this->staff)->getJson('/api/v1/desk')->assertOk()->assertJsonPath('hotel.name', 'Amande')->assertJsonCount(1, 'rooms');
    $this->postJson('/api/v1/guests', ['name' => 'Amal Demo'])->assertCreated();
    $this->getJson('/api/v1/guests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Amal Demo');
    $this->assertDatabaseHas('guests', ['hotel_id' => $this->hotel, 'name' => 'Amal Demo']);
    $this->postJson('/api/v1/guests', ['name' => '', 'hotel_id' => $this->other])->assertUnprocessable()->assertJsonValidationErrors(['name', 'hotel_id']);
});

it('requires an authenticated staff member with reception access', function () {
    $this->getJson('/api/v1/desk')->assertUnauthorized();
    $this->staff->forceFill(['role_id' => DB::table('roles')->where('code', 'housekeeping')->value('id')])->save();
    $this->actingAs($this->staff)->getJson('/api/v1/guests')->assertForbidden();
    $this->postJson('/api/v1/guests', ['name' => 'Demo'])->assertForbidden();
});
