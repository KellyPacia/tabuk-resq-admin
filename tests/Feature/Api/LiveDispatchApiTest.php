<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\ResponderLocation;
use App\Models\User;

function liveDispatchToken(User $user): string
{
    return $user->createToken('live-dispatch-test')->plainTextToken;
}

test('on-duty responders receive unassigned new incidents as alerts with a distance', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
        'last_latitude' => 17.4136,
        'last_longitude' => 121.4444,
        'last_location_at' => now(),
    ]);

    $incident = Incident::factory()->create([
        'status' => 'new',
        'assigned_user_id' => null,
        'latitude' => 17.4300,
        'longitude' => 121.4600,
        'reported_at' => now(),
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($responder))
        ->getJson('/api/responder/alerts');

    $response->assertOk()
        ->assertJsonCount(1, 'alerts')
        ->assertJsonPath('alerts.0.id', $incident->id)
        ->assertJsonPath('alerts.0.is_available', true)
        ->assertJsonPath('alerts.0.status', 'new');

    expect($response->json('alerts.0.distance_km'))->toBeGreaterThan(0.0)
        ->and($response->json('alerts.0.eta_minutes'))->toBeGreaterThan(0);
});

test('off-duty responders do not receive broadcast alerts', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => false]);

    Incident::factory()->create(['status' => 'new', 'assigned_user_id' => null]);

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($responder))
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonCount(0, 'alerts');
});

test('the first responder to accept gets the incident and everyone else is told it is taken', function () {
    $first = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);
    $second = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $incident = Incident::factory()->create(['status' => 'new', 'assigned_user_id' => null]);

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($first))
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertOk()
        ->assertJsonPath('id', $incident->id)
        ->assertJsonPath('status', 'dispatched');

    $incident->refresh();

    expect($incident->assigned_user_id)->toBe($first->id)
        ->and($incident->accepted_at)->not->toBeNull()
        ->and($incident->dispatched_at)->not->toBeNull();

    $this->assertDatabaseHas('incident_status_histories', [
        'incident_id' => $incident->id,
        'from_status' => 'new',
        'to_status' => 'dispatched',
        'user_id' => $first->id,
    ]);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($second))
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($second))
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonCount(0, 'alerts');

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($first))
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonCount(1, 'alerts')
        ->assertJsonPath('alerts.0.id', $incident->id)
        ->assertJsonPath('alerts.0.is_available', false);
});

test('a responder can report a location only while tracking their own incident', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);
    $other = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
    ]);

    $foreign = Incident::factory()->create([
        'assigned_user_id' => $other->id,
        'status' => 'en_route',
    ]);

    $token = liveDispatchToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 17.4200,
            'longitude' => 121.4500,
            'speed' => 42.5,
            'heading' => 90,
        ])
        ->assertCreated()
        ->assertJsonPath('incident_id', $incident->id)
        ->assertJsonPath('latitude', 17.42);

    $location = ResponderLocation::query()->firstOrFail();

    expect($location->user_id)->toBe($responder->id)
        ->and($location->speed)->toBe(42.5);

    $responder->refresh();

    expect($responder->last_latitude)->toBe(17.42)
        ->and($responder->last_longitude)->toBe(121.45)
        ->and($responder->last_location_at)->not->toBeNull();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/responder/location', [
            'incident_id' => $foreign->id,
            'latitude' => 17.4200,
            'longitude' => 121.4500,
        ])
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 91,
            'longitude' => 121.4500,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['latitude']);
});

test('location reports are rejected once the incident is closed', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'resolved',
    ]);

    $this->withHeader('Authorization', 'Bearer '.liveDispatchToken($responder))
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 17.4200,
            'longitude' => 121.4500,
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Tracking has ended for this incident.');

    expect(ResponderLocation::query()->count())->toBe(0);
});

test('transporting a patient stores the nearest hospital by default and every status change is recorded', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);
    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4101,
        'longitude' => 121.4399,
    ]);

    Hospital::create([
        'name' => 'Far Hospital',
        'latitude' => 17.7000,
        'longitude' => 121.9000,
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
        'latitude' => 17.4110,
        'longitude' => 121.4400,
        'reported_at' => now()->subMinutes(20),
    ]);

    $token = liveDispatchToken($responder);

    // No destination in the request: the nearest active hospital is used.
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'transported'])
        ->assertOk()
        ->assertJsonPath('status', 'transported')
        ->assertJsonPath('hospital.name', 'Kalinga Provincial Hospital');

    expect($incident->refresh()->hospital_id)->toBe($hospital->id);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('status', 'resolved');

    $this->assertDatabaseHas('incident_status_histories', [
        'incident_id' => $incident->id,
        'from_status' => 'on_scene',
        'to_status' => 'transported',
    ]);
    $this->assertDatabaseHas('incident_status_histories', [
        'incident_id' => $incident->id,
        'from_status' => 'transported',
        'to_status' => 'resolved',
    ]);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'on_scene'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'This incident is already closed.');
});

test('citizens cannot accept incidents or report responder locations', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $incident = Incident::factory()->create(['status' => 'new', 'assigned_user_id' => null]);

    $token = liveDispatchToken($citizen);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/responder/location', [
            'incident_id' => $incident->id,
            'latitude' => 17.4200,
            'longitude' => 121.4500,
        ])
        ->assertForbidden();

    expect($incident->refresh()->assigned_user_id)->toBeNull();
});
