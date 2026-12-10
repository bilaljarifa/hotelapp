<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(new DateTime('2026-05-10 12:00:00 UTC'));
    $this->hotel = DB::table('hotels')->insertGetId(['slug' => 'amande', 'name' => 'Town Hotel Kenitra', 'city' => 'Kenitra']);
    $this->type = DB::table('room_types')->insertGetId(['hotel_id' => $this->hotel, 'name' => 'Double', 'rate_centimes' => 65000]);
    $this->rooms = [];
    foreach (['204', '205'] as $number) {
        $this->rooms[] = DB::table('rooms')->insertGetId(['hotel_id' => $this->hotel, 'room_type_id' => $this->type, 'number' => $number, 'status' => 'available']);
    }
    $this->manager = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'hotel_manager')->value('id')]);
    $this->cleaner = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => DB::table('roles')->where('code', 'housekeeping')->value('id')]);
    $this->booking = ['arrival' => '2026-05-10', 'departure' => '2026-05-13', 'room_type_id' => $this->type, 'nightly_centimes' => 65000,
        'name' => 'Ali Example', 'phone' => '0600000000', 'email' => 'ali@example.test', 'adults' => 2, 'children' => 0, 'request_id' => (string) Str::uuid()];
});

it('books a room type publicly once, honours its quote, and confirms it in the staff calendar', function () {
    $this->getJson('/api/v1/public/availability?arrival=2026-05-10&departure=2026-05-13')
        ->assertExactJson([['id' => $this->type, 'name' => 'Double', 'nightly_centimes' => 65000]]);
    $this->postJson('/api/v1/public/bookings', array_replace($this->booking, ['nightly_centimes' => 1]))->assertConflict();
    $this->assertDatabaseCount('guests', 0);
    $id = $this->postJson('/api/v1/public/bookings', $this->booking)->assertCreated()->assertJsonPath('total_centimes', 195000)->json('id');
    $this->postJson('/api/v1/public/bookings', $this->booking)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson('/api/v1/public/bookings', array_replace($this->booking, ['adults' => 1]))->assertConflict();
    $this->assertDatabaseCount('reservations', 1);
    $this->actingAs($this->manager)->getJson('/api/v1/reservations/calendar?start=2026-05-10')->assertOk()
        ->assertJsonPath('stays.0.id', $id)->assertJsonPath('stays.0.booking_source', 'Direct');
});

it('moves only to a free same-rate room and carries the account through checkout', function () {
    $id = $this->postJson('/api/v1/public/bookings', $this->booking)->assertCreated()->json('id');
    $base = "/api/v1/reservations/$id";
    $this->actingAs($this->manager)->postJson($base.'/check-in')->assertNoContent();
    $this->postJson($base.'/folio/deposits', ['amount_mad' => '50', 'payment_method' => 'cash', 'request_id' => (string) Str::uuid()])->assertNoContent();
    [$old, $new] = $this->rooms;
    $move = ['from_room' => $old, 'to_room' => $new, 'released_status' => 'out_of_service'];
    DB::table('room_types')->where('id', $this->type)->update(['rate_centimes' => 68000]);
    $this->patchJson($base.'/move', $move)->assertConflict();
    DB::table('room_types')->where('id', $this->type)->update(['rate_centimes' => 65000]);
    $conflict = $this->postJson('/api/v1/reservations', ['guest_name' => 'Next Guest', 'room_id' => $new,
        'arrival' => '2026-05-12', 'departure' => '2026-05-14'])->assertCreated()->json('id');
    $this->patchJson($base.'/move', $move)->assertConflict();
    $this->deleteJson('/api/v1/reservations/'.$conflict)->assertNoContent();
    $this->travelTo(new DateTime('2026-05-11 12:00:00 UTC'));
    $this->patchJson($base.'/move', $move)->assertNoContent();
    $this->assertDatabaseHas('rooms', ['id' => $old, 'status' => 'out_of_service']);
    $this->assertDatabaseHas('rooms', ['id' => $new, 'status' => 'occupied']);
    $this->postJson($base.'/check-out')->assertNoContent();
    $this->getJson($base.'/invoice')->assertOk()->assertJsonPath('paid_mad', '50.00')->assertJsonPath('balance_mad', '1900.00')
        ->assertJsonPath('items.0.description', 'Room 204')->assertJsonPath('items.0.quantity', 1)
        ->assertJsonPath('items.1.description', 'Room 205')->assertJsonPath('items.1.quantity', 2);
    $this->assertDatabaseCount('invoices', 1);
});

it('closes successive shifts without counting old cash or card receipts again', function () {
    $id = $this->postJson('/api/v1/public/bookings', $this->booking)->assertCreated()->json('id');
    $this->actingAs($this->manager);
    foreach (['cash', 'card'] as $method) {
        $this->postJson("/api/v1/reservations/$id/folio/deposits", ['amount_mad' => '50.25', 'payment_method' => $method,
            'request_id' => (string) Str::uuid()])->assertNoContent();
    }
    $drawer = '/api/v1/drawer?date=2026-05-10';
    $this->getJson($drawer)->assertJsonPath('cash_centimes', 5025);
    $close = ['date' => '2026-05-10', 'opening' => '100', 'counted' => '149.25', 'previous_id' => null,
        'request_id' => (string) Str::uuid(), 'expected_cash' => 5025];
    $this->postJson('/api/v1/drawer', $close)->assertNoContent();
    $this->postJson('/api/v1/drawer', $close)->assertNoContent();
    $last = $this->getJson($drawer)->assertJsonCount(1, 'closings')->assertJsonPath('cash_centimes', 0)
        ->assertJsonPath('closings.0.counted_centimes', 14925)->json('closings.0.id');
    $this->postJson('/api/v1/drawer', array_replace($close, ['request_id' => (string) Str::uuid()]))->assertConflict();
    $this->postJson('/api/v1/drawer', array_replace($close, ['request_id' => (string) Str::uuid(), 'previous_id' => $last,
        'expected_cash' => 0, 'opening' => '100', 'counted' => '100']))->assertNoContent();
});

it('shares assigned cleaning progress and upcoming arrival with the room board', function () {
    $this->postJson('/api/v1/public/bookings', array_replace($this->booking, ['arrival' => '2026-05-11']))->assertCreated();
    $room = $this->rooms[0];
    $this->actingAs($this->cleaner)->patchJson("/api/v1/rooms/$room/status", ['status' => 'cleaning_needed'])->assertNoContent();
    $this->getJson('/api/v1/housekeeping/staff')->assertJsonCount(1)->assertJsonPath('0.id', $this->cleaner->id);
    $this->patchJson("/api/v1/rooms/$room/assignment", ['cleaner_id' => $this->manager->id, 'previous_cleaner' => null])->assertUnprocessable();
    $this->patchJson("/api/v1/rooms/$room/assignment", ['cleaner_id' => $this->cleaner->id, 'previous_cleaner' => null, 'start' => true])->assertNoContent();
    $this->getJson('/api/v1/rooms')->assertJsonPath('0.cleaner', $this->cleaner->name)->assertJsonPath('0.next_arrival', '2026-05-11')
        ->assertJsonPath('0.cleaning_started_at', '2026-05-10 12:00:00');
    $this->patchJson("/api/v1/rooms/$room/status", ['status' => 'available'])->assertNoContent();
    $this->getJson('/api/v1/rooms')->assertJsonPath('0.cleaner_id', null)->assertJsonPath('0.cleaning_started_at', null);
});

it('reports actual occupancy, invoiced room charges and booking sources only to management', function () {
    $id = $this->postJson('/api/v1/public/bookings', $this->booking)->assertCreated()->json('id');
    $url = '/api/v1/reports?start=2026-05-10&end=2026-05-12';
    $this->actingAs($this->manager)->postJson("/api/v1/reservations/$id/check-in")->assertNoContent();
    $this->travelTo(new DateTime('2026-05-12 12:00:00 UTC'));
    $this->postJson("/api/v1/reservations/$id/check-out")->assertNoContent();
    $this->getJson($url)->assertOk()->assertJsonPath('occupied_nights', 2)->assertJsonPath('inventory_nights', 6)
        ->assertJsonPath('room_revenue_centimes', 195000)->assertJsonPath('sources.0.source', 'Direct')->assertJsonPath('sources.0.bookings', 1);
    $this->actingAs($this->cleaner)->getJson($url)->assertForbidden();
    $this->getJson('/api/v1/drawer?date=2026-05-12')->assertForbidden();
});
