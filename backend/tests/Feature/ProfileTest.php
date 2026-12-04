<?php

use App\Models\User;

it('requires authentication to read the staff profile', function () {
    $this->get('/api/v1/me', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('returns only the signed-in staff member’s profile fields', function () {
    $user = User::factory()->make(['id' => 42]);

    $this->actingAs($user, 'web')
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertExactJson($user->only(['id', 'name', 'email']));
});
