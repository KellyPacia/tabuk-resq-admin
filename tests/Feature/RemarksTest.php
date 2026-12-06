<?php

use App\Models\Incident;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\ResponderTeam;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('remarks.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the remarks table lists patient notes from care reports', function () {
    $user = User::factory()->create();

    $team = ResponderTeam::create([
        'name' => 'Alpha Team',
        'status' => 'available',
    ]);

    $incident = Incident::factory()->create([
        'reference_no' => 'RQ-2026-0401',
        'status' => 'resolved',
        'scene_location' => 'National Road, Bulanao',
    ]);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'status' => 'submitted',
        'date_of_incident' => '2026-10-12',
        'tag' => 'red',
        'team_id' => $team->id,
    ]);

    PcrPatient::create([
        'pcr_report_id' => $report->id,
        'name' => 'Marites B. Dawang',
        'age' => 34,
        'gender' => 'female',
        'condition_status' => 'critical',
        'remarks' => 'Conscious and oriented on arrival. Cervical collar applied.',
        'refused_transport' => true,
    ]);

    PcrPatient::create([
        'pcr_report_id' => $report->id,
        'name' => 'Jomar T. Bumidang',
        'remarks' => null,
    ]);

    $response = $this->actingAs($user)
        ->get(route('remarks.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('remarks/index')
        ->has('remarks.data', 1)
        ->where('remarks.data.0.patientName', 'Marites B. Dawang')
        ->where('remarks.data.0.referenceNo', 'RQ-2026-0401')
        ->where('remarks.data.0.team', 'Alpha Team')
        ->where('remarks.data.0.tag', 'red')
        ->where('remarks.data.0.refusedTransport', true)
        ->where('remarks.data.0.remarks', 'Conscious and oriented on arrival. Cervical collar applied.')
        ->where('stats.total', 1)
        ->where('stats.incidents', 1)
        ->where('stats.refusals', 1),
    );

    $filtered = $this->actingAs($user)
        ->get(route('remarks.index', [
            'current_team' => $user->currentTeam->slug,
            'search' => 'RQ-2026-0401',
        ]));

    $filtered->assertInertia(fn (Assert $page) => $page->has('remarks.data', 1));

    $missed = $this->actingAs($user)
        ->get(route('remarks.index', [
            'current_team' => $user->currentTeam->slug,
            'search' => 'RQ-1999-0001',
        ]));

    $missed->assertInertia(fn (Assert $page) => $page->has('remarks.data', 0));
});
