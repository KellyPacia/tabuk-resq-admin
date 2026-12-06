<?php

use App\Models\Ambulance;
use App\Models\Incident;
use App\Models\ResponderTeam;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('availability.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the availability table shows each team current incident', function () {
    $user = User::factory()->create();

    $ambulance = Ambulance::create([
        'unit_name' => 'Ambulance 02',
        'plate_no' => 'KAL 1202',
        'status' => 'on_mission',
    ]);

    $team = ResponderTeam::create([
        'name' => 'Bravo Team',
        'ambulance_id' => $ambulance->id,
        'status' => 'on_mission',
    ]);

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0401',
        'team_id' => $team->id,
        'status' => 'on_scene',
        'reported_at' => now()->subMinutes(25),
    ]);

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0402',
        'team_id' => $team->id,
        'status' => 'resolved',
        'reported_at' => now()->subDays(2),
    ]);

    $response = $this->actingAs($user)
        ->get(route('availability.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('availability/index')
        ->has('teams', 1)
        ->where('teams.0.name', 'Bravo Team')
        ->where('teams.0.status', 'on_mission')
        ->where('teams.0.ambulanceStatus', 'on_mission')
        ->where('teams.0.currentIncident.referenceNo', 'RQ-2026-0401')
        ->where('teams.0.currentIncident.status', 'on_scene')
        ->where('stats.onMission', 1),
    );
});
