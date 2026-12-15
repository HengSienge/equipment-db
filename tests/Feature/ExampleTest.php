<?php

test('returns service metadata on root endpoint', function () {
    $response = $this->getJson('/');

    $response->assertOk()
        ->assertJsonStructure(['service', 'endpoints']);
});

test('runs seed and benchmark commands cleanly on sample dataset', function () {
    $this->artisan('equipment:seed-benchmark --students=20 --items=30 --loans=60')
        ->assertSuccessful();

    $this->artisan('equipment:benchmark-indexes --iterations=2')
        ->assertSuccessful();
});
