<?php

use App\Models\Hospital;
use App\Models\User;

function nearestHospitalToken(User $user): string
{
    return $user->createToken('nearest-hospital-test')->plainTextToken;
}

test('active hospitals are returned nearest first with their distance in kilometres', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    Hospital::factory()->create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4101,
        'longitude' => 121.4399,
    ]);

    Hospital::factory()->create([
        'name' => 'Saint Peter Claver Hospital',
        'latitude' => 17.4681,
        'longitude' => 121.4664,
    ]);

    Hospital::factory()->create([
        'name' => 'Pinukpuk District Hospital',
        'latitude' => 17.5600,
        'longitude' => 121.3400,
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.nearestHospitalToken($responder))
        ->getJson('/api/hospitals/nearest?lat=17.4100&lng=121.4400');

    $response->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.name', 'Kalinga Provincial Hospital')
        ->assertJsonPath('1.name', 'Saint Peter Claver Hospital');

    expect($response->json('0.distance_km'))->toBeLessThan(0.1)
        ->and($response->json('1.distance_km'))->toBeGreaterThan(0.0);
});

test('inactive hospitals and hospitals without a pin are left out', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    Hospital::factory()->create(['name' => 'Active Hospital', 'latitude' => 17.41, 'longitude' => 121.44]);
    Hospital::factory()->inactive()->create(['name' => 'Closed Hospital', 'latitude' => 17.41, 'longitude' => 121.44]);
    Hospital::factory()->create(['name' => 'Unpinned Hospital', 'latitude' => null, 'longitude' => null]);

    $this->withHeader('Authorization', 'Bearer '.nearestHospitalToken($responder))
        ->getJson('/api/hospitals/nearest?lat=17.41&lng=121.44')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Active Hospital');
});

test('the nearest hospital query needs a latitude and a longitude', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->withHeader('Authorization', 'Bearer '.nearestHospitalToken($responder))
        ->getJson('/api/hospitals/nearest')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lat', 'lng']);

    $this->withHeader('Authorization', 'Bearer '.nearestHospitalToken($responder))
        ->getJson('/api/hospitals/nearest?lat=200&lng=121.44')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lat']);
});

test('guests cannot list hospitals', function () {
    $this->getJson('/api/hospitals/nearest?lat=17.41&lng=121.44')
        ->assertUnauthorized();
});
