<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('opens a staff session and invalidates it on sign-out', function () {
    $user = User::factory()->create(['password' => 'demo-test-password']);
    $this->postJson('/api/v1/session', ['email' => $user->email, 'password' => 'demo-test-password'])
        ->assertNoContent();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $user->id);
    $this->deleteJson('/api/v1/session')->assertNoContent();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('rejects incorrect credentials and keeps the visitor signed out', function () {
    $user = User::factory()->create();
    $this->postJson('/api/v1/session', ['email' => $user->email, 'password' => 'incorrect'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->assertGuest('web');
});
