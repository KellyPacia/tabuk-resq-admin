<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\PcrReport;
use App\Models\User;

function responderToken(User $user): string
{
    return $user->createToken('responder-test')->plainTextToken;
}

test('the responder alert feed only lists assigned active incidents, newest first', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);
    $other = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $older = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
        'reported_at' => now()->subHours(2),
    ]);

    $newer = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
        'reported_at' => now()->subMinutes(10),
    ]);

    Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'resolved',
    ]);

    Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'cancelled',
    ]);

    Incident::factory()->create([
        'assigned_user_id' => $other->id,
        'status' => 'dispatched',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.responderToken($responder))
        ->getJson('/api/responder/alerts');

    $response->assertOk()
        ->assertJsonCount(2, 'alerts')
        ->assertJsonPath('alerts.0.id', $newer->id)
        ->assertJsonPath('alerts.1.id', $older->id)
        ->assertJsonPath('alerts.0.status', 'en_route');
});

test('citizens cannot use responder endpoints', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $incident = Incident::factory()->create(['assigned_user_id' => $citizen->id]);

    $token = responderToken($citizen);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/responder/alerts')
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->patchJson('/api/responder/duty', ['duty_status' => 'available'])
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'en_route'])
        ->assertForbidden();
});

test('a responder can go on duty and off duty from the app', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false,
        'duty_started_at' => null,
    ]);

    $token = responderToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->patchJson('/api/responder/duty', ['duty_status' => 'available'])
        ->assertOk()
        ->assertJsonPath('duty_status', 'available')
        ->assertJsonPath('on_duty', true);

    $responder->refresh();

    expect($responder->on_duty)->toBeTrue()
        ->and($responder->duty_started_at)->not->toBeNull();

    $startedAt = $responder->duty_started_at;

    $this->travel(5)->minutes();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->patchJson('/api/responder/duty', ['duty_status' => 'on_mission'])
        ->assertOk()
        ->assertJsonPath('on_duty', true);

    expect($responder->refresh()->duty_started_at->equalTo($startedAt))->toBeTrue();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->patchJson('/api/responder/duty', ['duty_status' => 'off_duty'])
        ->assertOk()
        ->assertJsonPath('on_duty', false);

    expect($responder->refresh()->on_duty)->toBeFalse();
});

test('resolving an incident sets the responder duty status back to available', function () {
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'approved',
        'on_duty' => true,
        'duty_status' => 'on_mission',
    ]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'transported',
    ]);

    $this->withHeader('Authorization', 'Bearer '.responderToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('status', 'resolved');

    $responder->refresh();

    expect($responder->duty_status)->toBe('available')
        ->and($responder->on_duty)->toBeTrue();
});

test('an invalid duty status returns a json validation error', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->withHeader('Authorization', 'Bearer '.responderToken($responder))
        ->patchJson('/api/responder/duty', ['duty_status' => 'sleeping'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['duty_status']);
});

test('duty status variants are normalized to stored values', function () {
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'approved',
        'on_duty' => false,
    ]);

    $token = responderToken($responder);

    foreach ([
        'on mission' => 'on_mission',
        'onMission' => 'on_mission',
        'off duty' => 'off_duty',
        'offDuty' => 'off_duty',
        'AVAILABLE' => 'available',
    ] as $input => $expected) {
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/responder/duty', ['duty_status' => $input])
            ->assertOk()
            ->assertJsonPath('duty_status', $expected);
    }
});

test('a responder can advance the status of an assigned incident and the pcr keeps the time', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
        'reported_at' => now()->subMinutes(15),
    ]);

    $token = responderToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', [
            'status' => 'en_route',
            'note' => 'Crew left the station.',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'en_route');

    $incident->refresh();
    $report = PcrReport::query()->where('incident_id', $incident->id)->firstOrFail();

    expect($incident->status)->toBe('en_route')
        ->and($report->time_en_route_scene)->not->toBeNull()
        ->and($report->status_note)->toBe('Crew left the station.');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'on_scene'])
        ->assertOk();

    expect($report->refresh()->time_arrived_scene)->not->toBeNull();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('status', 'resolved');

    expect($incident->refresh()->resolved_at)->not->toBeNull();
});

test('a responder cannot update an incident assigned to someone else', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $other = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $other->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.responderToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'on_scene'])
        ->assertForbidden();

    expect($incident->refresh()->status)->toBe('dispatched');
});

test('statuses outside the field list are rejected', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.responderToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'cancelled'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

test('an incident can be resolved directly from on_scene without a hospital id', function () {
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'approved',
        'on_duty' => true,
        'duty_status' => 'on_mission',
    ]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $token = responderToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('status', 'resolved');

    expect($incident->refresh()->status)->toBe('resolved')
        ->and($incident->resolved_at)->not->toBeNull();

    $responder->refresh();

    expect($responder->duty_status)->toBe('available');

    $this->assertDatabaseHas('incident_status_histories', [
        'incident_id' => $incident->id,
        'from_status' => 'on_scene',
        'to_status' => 'resolved',
    ]);
});

test('an incident resolved directly from on_scene can record a hospital id', function () {
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'approved',
        'on_duty' => true,
        'duty_status' => 'on_mission',
    ]);
    $hospital = Hospital::factory()->create(['name' => 'Direct Hospital']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $token = responderToken($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/status', [
            'status' => 'resolved',
            'hospital_id' => $hospital->id,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('hospital.id', $hospital->id);

    expect($incident->refresh()->hospital_id)->toBe($hospital->id);
});
