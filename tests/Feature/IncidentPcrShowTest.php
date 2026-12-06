<?php

use App\Models\Incident;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the admin incident page includes PCR data when a PCR exists', function () {
    $admin = User::factory()->create();

    $incident = Incident::factory()->create([
        'accident_type' => 'vehicle_collision',
        'severity' => 'serious',
    ]);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'status' => 'submitted',
        'submitted_at' => now(),
        'submitted_by' => $admin->id,
    ]);

    PcrPatient::create([
        'pcr_report_id' => $report->id,
        'name' => 'Juan Dela Cruz',
        'age' => 30,
        'gender' => 'Male',
    ]);

    $this->actingAs($admin)
        ->get(route('incidents.show', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/show')
            ->where('pcr', fn ($pcr) => $pcr !== null)
            ->where('incident.pcr', fn ($pcr) => $pcr !== null)
            ->where('incident.pcr.status', 'submitted')
            ->where('incident.pcr.patients.0.name', 'Juan Dela Cruz'),
        );
});

test('the admin incident page has null PCR when none exists', function () {
    $admin = User::factory()->create();

    $incident = Incident::factory()->create([
        'accident_type' => 'vehicle_collision',
        'severity' => 'serious',
    ]);

    $this->actingAs($admin)
        ->get(route('incidents.show', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/show')
            ->where('pcr', null)
            ->where('incident.pcr', null),
        );
});
