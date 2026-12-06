<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\ResponderLocation;
use App\Models\User;

function trackingToken(User $user): string
{
    return $user->createToken('citizen-tracking-test')->plainTextToken;
}

test('the citizen who filed the incident sees the accepted responder and their latest position', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'name' => 'Crew Leader',
        'phone' => '09175550123',
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'status' => 'new',
    ]);

    $responderToken = trackingToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$responderToken)
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertOk();

    $this->withHeader('Authorization', 'Bearer '.$responderToken)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'en_route'])
        ->assertOk();

    // The newest ping is sent first, so the payload must order the saved
    // positions by recorded_at rather than by insertion order.
    $newest = now();

    $this->travelTo($newest);
    $this->withHeader('Authorization', 'Bearer '.$responderToken)
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 17.4123,
            'longitude' => 121.4567,
            'speed' => 42.5,
            'heading' => 90,
        ])
        ->assertCreated();

    $this->travelTo($newest->copy()->subMinutes(5));
    $this->withHeader('Authorization', 'Bearer '.$responderToken)
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 17.4011,
            'longitude' => 121.4011,
            'speed' => 12,
            'heading' => 10,
        ])
        ->assertCreated();

    $response = $this->withHeader('Authorization', 'Bearer '.trackingToken($citizen))
        ->getJson('/api/incidents/'.$incident->id);

    $response->assertOk()
        ->assertJsonPath('responder.id', $responder->id)
        ->assertJsonPath('responder.name', 'Crew Leader')
        ->assertJsonPath('responder.phone', '09175550123')
        ->assertJsonPath('responder.status', 'en_route')
        ->assertJsonPath('hospital', null)
        ->assertJsonPath('responder.location_updated_at', $newest->toIso8601String());

    expect((float) $response->json('responder.latitude'))->toBe(17.4123)
        ->and((float) $response->json('responder.longitude'))->toBe(121.4567)
        ->and((float) $response->json('responder.speed'))->toBe(42.5)
        ->and((float) $response->json('responder.heading'))->toBe(90.0);
});

test('an incident without an accepted responder reports no responder', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => null,
        'status' => 'new',
    ]);

    $this->withHeader('Authorization', 'Bearer '.trackingToken($citizen))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('responder', null);
});

test('another citizen cannot see the responder position', function () {
    $owner = User::factory()->create(['role' => 'citizen']);
    $stranger = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $incident = Incident::factory()->create([
        'reporter_id' => $owner->id,
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
    ]);

    ResponderLocation::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'latitude' => 17.41,
        'longitude' => 121.44,
        'recorded_at' => now(),
    ]);

    $this->withHeader('Authorization', 'Bearer '.trackingToken($stranger))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.trackingToken($stranger))
        ->getJson('/api/incidents')
        ->assertOk()
        ->assertJsonCount(0);
});

test('an admin may view any incident with the responder position', function () {
    $owner = User::factory()->create(['role' => 'citizen']);
    $admin = User::factory()->create(['role' => 'admin']);
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $incident = Incident::factory()->create([
        'reporter_id' => $owner->id,
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
    ]);

    $this->withHeader('Authorization', 'Bearer '.trackingToken($admin))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('responder.id', $responder->id);
});

test('the citizen sees the hospital destination once the patient is transported', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4321,
        'longitude' => 121.4455,
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.trackingToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', [
            'status' => 'transported',
            'hospital_id' => $hospital->id,
        ])
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $response = $this->withHeader('Authorization', 'Bearer '.trackingToken($citizen))
        ->getJson('/api/incidents/'.$incident->id);

    $response->assertOk()
        ->assertJsonPath('status', 'transported')
        ->assertJsonPath('hospital.id', $hospital->id)
        ->assertJsonPath('hospital.name', 'Kalinga Provincial Hospital')
        ->assertJsonPath('disposition', 'Patient taken to Kalinga Provincial Hospital');

    // Citizens only get the hospital's public name and address.
    expect($response->json('hospital'))->not->toHaveKey('latitude')
        ->and($response->json('hospital'))->not->toHaveKey('longitude');
});

test('the citizen incident list carries the responder position and only their own reports', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $stranger = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'name' => 'Rescue One',
    ]);

    $active = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
        'reported_at' => now()->subMinutes(3),
    ]);

    $unassigned = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => null,
        'status' => 'new',
        'reported_at' => now()->subHour(),
    ]);

    Incident::factory()->create(['reporter_id' => $stranger->id]);

    ResponderLocation::create([
        'incident_id' => $active->id,
        'user_id' => $responder->id,
        'latitude' => 17.42,
        'longitude' => 121.46,
        'speed' => 20,
        'heading' => 180,
        'recorded_at' => now(),
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.trackingToken($citizen))
        ->getJson('/api/incidents');

    $response->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', $active->id)
        ->assertJsonPath('0.responder.name', 'Rescue One')
        ->assertJsonPath('0.responder.status', 'on_scene')
        ->assertJsonPath('1.id', $unassigned->id)
        ->assertJsonPath('1.responder', null);

    expect((float) $response->json('0.responder.latitude'))->toBe(17.42)
        ->and((float) $response->json('0.responder.longitude'))->toBe(121.46);
});

test('the incident list and detail require a signed-in account', function () {
    $incident = Incident::factory()->create();

    $this->getJson('/api/incidents')->assertUnauthorized();
    $this->getJson('/api/incidents/'.$incident->id)->assertUnauthorized();
});
