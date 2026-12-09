<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->hotel = DB::table('hotels')->insertGetId(['slug' => 'test', 'name' => 'Test hotel', 'city' => 'Kenitra']);
    $this->other = DB::table('hotels')->insertGetId(['slug' => 'other', 'name' => 'Other hotel', 'city' => 'Rabat']);
    $this->staff = fn ($hotel, $role) => User::factory()->create([
        'hotel_id' => $hotel, 'role_id' => DB::table('roles')->where('code', $role)->value('id'),
    ]);
});

it('carries an open note to the next shift and keeps the first acknowledgment', function () {
    $author = ($this->staff)($this->hotel, 'receptionist');
    $manager = ($this->staff)($this->hotel, 'hotel_manager');
    $id = $this->actingAs($author)->postJson('/api/v1/handovers', ['message' => 'Check the evening delivery.'])
        ->assertCreated()->json('id');
    $this->actingAs($manager)->getJson('/api/v1/desk')->assertJsonPath('openHandovers', 1);
    $this->getJson('/api/v1/handovers')->assertOk()->assertJsonPath('data.0.author', $author->name);
    $this->patchJson("/api/v1/handovers/$id/handle")->assertNoContent();
    $this->actingAs($author)->patchJson("/api/v1/handovers/$id/handle")->assertNoContent();
    $this->getJson('/api/v1/handovers?status=handled')->assertJsonPath('data.0.handler', $manager->name);
    $this->getJson('/api/v1/handovers')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/desk')->assertJsonPath('openHandovers', 0);
});

it('links reservations within the property and limits handovers to its front desk', function () {
    $this->getJson('/api/v1/handovers')->assertUnauthorized();
    $type = DB::table('room_types')->insertGetId(['hotel_id' => $this->hotel, 'name' => 'Double', 'rate_centimes' => 45000]);
    $room = DB::table('rooms')->insertGetId(['hotel_id' => $this->hotel, 'room_type_id' => $type, 'number' => '204', 'status' => 'available']);
    $guest = DB::table('guests')->insertGetId(['hotel_id' => $this->hotel, 'name' => 'Test Guest']);
    $stay = $this->actingAs(($this->staff)($this->hotel, 'receptionist'))->postJson('/api/v1/reservations', [
        'room_id' => $room, 'guest_id' => $guest, 'arrival' => today()->addDay()->toDateString(), 'departure' => today()->addDays(2)->toDateString(),
    ])->assertCreated()->json('id');
    $note = ['message' => 'Arriving after 23:00.', 'reservation_id' => $stay];
    $this->postJson('/api/v1/handovers', ['message' => '  '])->assertUnprocessable();
    $id = $this->postJson('/api/v1/handovers', $note)->assertCreated()->json('id');
    $this->getJson('/api/v1/handovers')->assertJsonPath('data.0.room', '204')->assertJsonPath('data.0.guest', 'Test Guest');
    $this->actingAs(($this->staff)($this->other, 'hotel_manager'))->getJson('/api/v1/handovers')->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/handovers', $note)->assertUnprocessable()->assertJsonValidationErrors('reservation_id');
    $this->patchJson("/api/v1/handovers/$id/handle")->assertNotFound();
    $this->actingAs(($this->staff)($this->hotel, 'housekeeping'))->getJson('/api/v1/handovers')->assertForbidden();
    $this->postJson('/api/v1/handovers', $note)->assertForbidden();
    $this->patchJson("/api/v1/handovers/$id/handle")->assertForbidden();
});
