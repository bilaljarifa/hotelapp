<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->hotel = DB::table('hotels')->insertGetId(['name' => 'Atlas', 'slug' => 'atlas', 'city' => 'Rabat']);
    $this->other = DB::table('hotels')->insertGetId(['name' => 'Other', 'slug' => 'other', 'city' => 'Fès']);
    $this->roles = DB::table('roles')->pluck('id', 'code');
    $this->manager = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => $this->roles['hotel_manager']]);
    $this->details = ['name' => 'Amal', 'email' => 'amal@example.test', 'role' => 'receptionist', 'password' => 'demo-staff-test-12'];
});

it('assigns new employees to the manager’s hotel and enforces their saved role', function () {
    $this->actingAs($this->manager)->getJson('/api/v1/me')->assertJsonPath('role', 'hotel_manager');
    $id = $this->postJson('/api/v1/team', $this->details)->assertCreated()->assertJsonMissingPath('password')->json('id');
    $member = User::findOrFail($id);
    expect($member->hotel_id)->toBe($this->hotel)->and(Hash::check($this->details['password'], $member->password))->toBeTrue();
    $this->postJson('/api/v1/team', $this->details)->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->getJson('/api/v1/team')->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.password');
    $this->actingAs($member)->getJson('/api/v1/me')->assertJsonPath('role', 'receptionist');
    $this->getJson('/api/v1/desk')->assertOk();
    $this->getJson('/api/v1/team')->assertForbidden();
    $this->actingAs($this->manager)->patchJson('/api/v1/team/'.$id, ['role' => 'housekeeping'])->assertNoContent();
    $this->actingAs($member->fresh())->getJson('/api/v1/me')->assertJsonPath('workspace', 'housekeeping');
    $this->getJson('/api/v1/desk')->assertForbidden();
    $this->getJson('/api/v1/rooms')->assertOk();
});

it('protects manager assignments and limits staff administration to one property', function () {
    $outsider = User::factory()->create(['hotel_id' => $this->other, 'role_id' => $this->roles['receptionist']]);
    $this->getJson('/api/v1/team')->assertUnauthorized();
    $this->actingAs($this->manager)->getJson('/api/v1/team')->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/team', $this->details + ['hotel_id' => $this->other])->assertUnprocessable();
    foreach (['hotel_manager', 'super_admin'] as $role) {
        $this->postJson('/api/v1/team', array_replace($this->details, ['role' => $role]))->assertUnprocessable();
    }
    $this->patchJson('/api/v1/team/'.$outsider->id, ['role' => 'housekeeping'])->assertNotFound();
    $this->patchJson('/api/v1/team/'.$this->manager->id, ['role' => 'housekeeping'])->assertForbidden();
    foreach (['receptionist', 'housekeeping'] as $role) {
        $staff = User::factory()->create(['hotel_id' => $this->hotel, 'role_id' => $this->roles[$role]]);
        $this->actingAs($staff)->getJson('/api/v1/team')->assertForbidden();
        $this->postJson('/api/v1/team', $this->details)->assertForbidden();
        $this->patchJson('/api/v1/team/'.$staff->id, ['role' => 'receptionist'])->assertForbidden();
    }
});

it('rejects local demo credentials outside the local environment', function () {
    User::factory()->create(['email' => 'manager@example.test', 'password' => 'HotelFlow-Manager-Demo-204']);
    $this->postJson('/api/v1/session', ['email' => 'manager@example.test', 'password' => 'HotelFlow-Manager-Demo-204'])
        ->assertUnprocessable();
    $this->assertGuest('web');
});
