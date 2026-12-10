<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->hotel = DB::table('hotels')->insertGetId(['slug'=>'b','name'=>'Booking hotel','city'=>'Rabat']);
    $this->other = DB::table('hotels')->insertGetId(['slug'=>'c','name'=>'Other hotel','city'=>'Fès']);
    $type = DB::table('room_types')->insertGetId(['hotel_id'=>$this->hotel,'name'=>'Double','rate_centimes'=>65000]);
    $room = DB::table('rooms')->insertGetId(['hotel_id'=>$this->hotel,'room_type_id'=>$type,'number'=>'201','status'=>'available']);
    $guest = DB::table('guests')->insertGetId(['hotel_id'=>$this->hotel,'name'=>'Nora Demo']);
    $this->staff = User::factory()->create(['hotel_id'=>$this->hotel,'role_id'=>DB::table('roles')->where('code','receptionist')->value('id')]);
    $this->actingAs($this->staff);
    $this->stay = ['room_id'=>$room,'guest_id'=>$guest,'arrival'=>today()->addDays(7)->toDateString(),'departure'=>today()->addDays(9)->toDateString()];
});

it('prices the stay on the server and permits turnover on departure day', function () {
    $response = $this->postJson('/api/v1/reservations', $this->stay + ['total_centimes'=>1])->assertCreated()->assertJsonPath('total_centimes',130000);
    $id = $response->json('id');
    $this->postJson('/api/v1/reservations', $this->stay)->assertConflict();
    $query = http_build_query(array_intersect_key($this->stay, array_flip(['arrival','departure'])));
    $this->getJson('/api/v1/availability?'.$query)->assertExactJson([]);
    $this->postJson('/api/v1/reservations', array_replace($this->stay, ['arrival'=>$this->stay['departure'],'departure'=>today()->addDays(10)->toDateString()]))->assertCreated();
    $this->deleteJson('/api/v1/reservations/'.$id)->assertNoContent();
    $this->getJson('/api/v1/availability?'.$query)->assertJsonCount(1);
    $this->postJson('/api/v1/reservations', $this->stay)->assertCreated();
});

it('rejects invalid dates and unavailable rooms', function () {
    $this->postJson('/api/v1/reservations', array_replace($this->stay,['departure'=>$this->stay['arrival']]))
        ->assertUnprocessable()->assertJsonValidationErrors('departure');
    DB::table('rooms')->where('id',$this->stay['room_id'])->update(['status'=>'maintenance']);
    $this->postJson('/api/v1/reservations', $this->stay)->assertConflict();
    $this->assertDatabaseCount('reservations',0);
});

it('finds checked-in and completed stays by guest, room and reservation reference', function () {
    $id = $this->postJson('/api/v1/reservations', $this->stay)->assertCreated()->json('id');
    $this->travelTo(new DateTimeImmutable($this->stay['arrival'].' 12:00:00 UTC'));
    $this->postJson("/api/v1/reservations/$id/check-in")->assertNoContent();
    $current = '/api/v1/reservations?status=checked_in&search=';
    $past = '/api/v1/reservations?status=checked_out&search=';
    foreach (['Nora', '201', '%23'.$id] as $search) {
        $this->getJson($current.$search)->assertOk()->assertJsonPath('data.0.id', $id);
    }
    $this->getJson($current.'Unknown')->assertJsonCount(0, 'data');
    $this->getJson($past.'201')->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/reservations/$id/check-out")->assertNoContent();
    $this->getJson($current.'Nora')->assertJsonCount(0, 'data');
    $this->getJson($past.'Nora')->assertJsonPath('data.0.id', $id);
    $this->staff->forceFill(['hotel_id' => $this->other])->save();
    $this->getJson($past.'%23'.$id)->assertJsonCount(0, 'data');
});

it('shows a stay crossing the calendar boundary and releases its checkout night', function () {
    $id = $this->postJson('/api/v1/reservations', $this->stay)->assertCreated()->json('id');
    $url = '/api/v1/reservations/calendar?start='.today()->addDays(8)->toDateString();
    $this->getJson($url)->assertOk()->assertJsonCount(7, 'days')
        ->assertJsonPath('stays.0.id', $id)->assertJsonPath('days.0.available', [])
        ->assertJsonPath('days.1.available.0', $this->stay['room_id']);
    $this->deleteJson('/api/v1/reservations/'.$id)->assertNoContent();
    $this->getJson($url)->assertJsonCount(0, 'stays')->assertJsonPath('days.0.available.0', $this->stay['room_id']);
    $this->postJson('/api/v1/reservations', $this->stay)->assertCreated();
    $this->staff->forceFill(['hotel_id' => $this->other])->save();
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'stays')->assertJsonPath('days.0.available', []);
});

it('isolates guest references, reservation visibility and cancellation', function () {
    $otherGuest = DB::table('guests')->insertGetId(['hotel_id'=>$this->other,'name'=>'Private guest']);
    $this->postJson('/api/v1/reservations', array_replace($this->stay,['guest_id'=>$otherGuest]))->assertNotFound();
    $id = $this->postJson('/api/v1/reservations', $this->stay)->assertCreated()->json('id');
    $this->staff->forceFill(['hotel_id'=>$this->other])->save();
    $this->getJson('/api/v1/reservations')->assertJsonCount(0,'data');
    $this->deleteJson('/api/v1/reservations/'.$id)->assertNotFound();
    $this->staff->forceFill(['role_id'=>DB::table('roles')->where('code','housekeeping')->value('id')])->save();
    $this->postJson('/api/v1/reservations', $this->stay)->assertForbidden();
});
