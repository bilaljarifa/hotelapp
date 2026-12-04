<?php

it('serves the public API liveness contract', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['service' => 'HotelFlow', 'status' => 'ok']);
});
