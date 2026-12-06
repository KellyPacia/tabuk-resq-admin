<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\ResponderLocation;
use App\Models\User;

test('the live incident feed returns only incidents newer than the given id', function () {
    $admin = User::factory()->create();
    $team = $admin->currentTeam;

    $first = Incident::factory()->create(['latitude' => 17.41, 'longitude' => 121.44]);
    $second = Incident::factory()->create(['latitude' => 17.43, 'longitude' => 121.46]);

    $baseline = $this->actingAs($admin)
        ->getJson(route('dashboard.live-incidents', ['current_team' => $team->slug]))
        ->assertOk()
        ->assertJsonCount(0, 'incidents');

    $latestId = (int) $baseline->json('latest_id');
    expect($latestId)->toBeGreaterThanOrEqual($second->id);

    $this->actingAs($admin)
        ->getJson(route('dashboard.live-incidents', [
            'current_team' => $team->slug,
            'after_id' => $first->id,
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'incidents')
        ->assertJsonPath('incidents.0.id', $second->id)
        ->assertJsonPath('incidents.0.latitude', 17.43)
        ->assertJsonPath('incidents.0.status', $second->status)
        ->assertJsonPath('incidents.0.accident_type', $second->accident_type)
        ->assertJsonPath('incidents.0.severity', $second->severity);
});

test('only administrators can read the live dispatch feeds', function () {
    foreach (['citizen'] as $role) {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)
            ->getJson(route('dashboard.live-incidents', ['current_team' => $user->currentTeam->slug]))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('dashboard.tracking', ['current_team' => $user->currentTeam->slug]))
            ->assertForbidden();
    }
});

test('tracking reports the responder position, trail, distance and timeline', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'name' => 'Ada Reyes',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
        'latitude' => 17.4300,
        'longitude' => 121.4600,
        'dispatched_at' => now()->subMinutes(5),
    ]);

    $incident->recordStatusChange('dispatched', 'en_route', $responder->id, 'Crew left the station.');

    foreach ([[17.4200, 121.4500], [17.4250, 121.4550]] as [$latitude, $longitude]) {
        ResponderLocation::create([
            'incident_id' => $incident->id,
            'user_id' => $responder->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'speed' => 30,
            'recorded_at' => now()->subMinutes(2),
        ]);
    }

    $response = $this->actingAs($admin)
        ->getJson(route('dashboard.tracking', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk()
        ->assertJsonCount(1, 'active')
        ->assertJsonCount(0, 'recently_resolved')
        ->assertJsonPath('active.0.id', $incident->id)
        ->assertJsonPath('active.0.responder.name', 'Ada Reyes')
        ->assertJsonPath('active.0.responder.latitude', 17.425)
        ->assertJsonPath('active.0.destination.label', 'incident')
        ->assertJsonPath('active.0.timeline.0.status', 'en_route')
        ->assertJsonPath('active.0.timeline.0.by', 'Ada Reyes')
        ->assertJsonCount(2, 'active.0.trail');

    expect($response->json('active.0.distance_km'))->toBeGreaterThan(0.0)
        ->and($response->json('active.0.eta_minutes'))->toBeInt();
});

test('a transported incident points at the hospital and a resolved one reports delivery', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4400,
        'longitude' => 121.4700,
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'transported',
        'hospital_id' => $hospital->id,
        'dispatched_at' => now()->subMinutes(8),
    ]);

    ResponderLocation::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'latitude' => 17.4300,
        'longitude' => 121.4600,
        'speed' => 45,
        'recorded_at' => now(),
    ]);

    $this->actingAs($admin)
        ->getJson(route('dashboard.tracking', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk()
        ->assertJsonPath('active.0.destination.label', 'hospital')
        ->assertJsonPath('active.0.hospital.name', 'Kalinga Provincial Hospital')
        ->assertJsonPath('active.0.is_tracking', true)
        ->assertJsonPath('active.0.delivered_hospital', null);

    $incident->update(['status' => 'resolved', 'resolved_at' => now()]);

    $this->actingAs($admin)
        ->getJson(route('dashboard.tracking', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk()
        ->assertJsonCount(0, 'active')
        ->assertJsonCount(1, 'recently_resolved')
        ->assertJsonPath('recently_resolved.0.id', $incident->id)
        ->assertJsonPath('recently_resolved.0.delivered_hospital', 'Kalinga Provincial Hospital')
        ->assertJsonPath('recently_resolved.0.is_tracking', false);
});

test('tracking payloads expose status and drop closed incidents from active', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    $activeIncident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
        'latitude' => 17.4300,
        'longitude' => 121.4600,
        'dispatched_at' => now()->subMinutes(5),
    ]);

    $resolvedIncident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'resolved',
        'resolved_at' => now(),
        'hospital_id' => null,
        'latitude' => 17.4100,
        'longitude' => 121.4400,
    ]);

    $tracking = $this->actingAs($admin)
        ->getJson(route('dashboard.tracking', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk();

    expect(collect($tracking->json('active'))->pluck('id')->all())
        ->toContain($activeIncident->id)
        ->not->toContain($resolvedIncident->id)
        ->and($tracking->json('active.0.status'))->toBe('en_route');
});

test('manual dispatch still assigns directly and records the status change', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $incident = Incident::factory()->create(['status' => 'new', 'assigned_user_id' => null]);

    $this->actingAs($admin)
        ->patch(route('incidents.dispatch', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]), ['assigned_user_id' => $responder->id])
        ->assertRedirect();

    $incident->refresh();

    expect($incident->assigned_user_id)->toBe($responder->id)
        ->and($incident->status)->toBe('dispatched')
        ->and($incident->dispatched_at)->not->toBeNull();

    $this->assertDatabaseHas('incident_status_histories', [
        'incident_id' => $incident->id,
        'from_status' => 'new',
        'to_status' => 'dispatched',
        'user_id' => $admin->id,
    ]);
});
