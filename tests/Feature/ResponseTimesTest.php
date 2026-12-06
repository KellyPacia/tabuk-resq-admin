<?php

use App\Models\Ambulance;
use App\Models\Incident;
use App\Models\PcrReport;
use App\Models\ResponderTeam;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('analytics.response-times', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the response time table measures call to scene times', function () {
    $user = User::factory()->create();

    $ambulance = Ambulance::create([
        'unit_name' => 'Ambulance 01',
        'plate_no' => 'KAL 1201',
        'status' => 'on_mission',
    ]);

    $team = ResponderTeam::create([
        'name' => 'Alpha Team',
        'ambulance_id' => $ambulance->id,
        'status' => 'on_mission',
    ]);

    $incident = Incident::factory()->create([
        'reference_no' => 'RQ-2026-0700',
        'status' => 'transported',
        'scene_location' => 'National Road, Bulanao',
    ]);

    PcrReport::create([
        'incident_id' => $incident->id,
        'status' => 'submitted',
        'date_of_incident' => '2026-10-12',
        'time_of_call' => '08:00:00',
        'time_arrived_scene' => '08:13:00',
        'team_id' => $team->id,
        'ambulance_id' => $ambulance->id,
        'tag' => 'red',
    ]);

    $response = $this->actingAs($user)
        ->get(route('analytics.response-times', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('response-times/index')
        ->has('reports.data', 1)
        ->where('reports.data.0.referenceNo', 'RQ-2026-0700')
        ->where('reports.data.0.team', 'Alpha Team')
        ->where('reports.data.0.responseMinutes', 13)
        ->where('reports.data.0.withinTarget', false)
        ->where('stats.recorded', 1)
        ->where('stats.averageMinutes', 13)
        ->where('stats.withinTarget', 0),
    );
});
