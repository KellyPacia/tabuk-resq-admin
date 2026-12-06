<?php

use App\Models\Incident;
use App\Models\MonthlyReport;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('reports.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the report table lists monthly reports with incident totals', function () {
    $user = User::factory()->create();

    MonthlyReport::create([
        'title' => 'Incident Report of Emergency Response',
        'period_start' => '2026-10-01',
        'period_end' => '2026-10-31',
        'prepared_by' => 'Maria B. Dela Cruz',
        'status' => 'approved',
    ]);

    Incident::factory()->create([
        'status' => 'resolved',
        'patients_count' => 2,
        'reported_at' => '2026-10-12 09:00:00',
    ]);

    Incident::factory()->create([
        'status' => 'dispatched',
        'patients_count' => 1,
        'reported_at' => '2026-10-20 14:00:00',
    ]);

    Incident::factory()->create([
        'status' => 'resolved',
        'patients_count' => 5,
        'reported_at' => '2026-09-05 08:00:00',
    ]);

    $response = $this->actingAs($user)
        ->get(route('reports.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('reports/index')
        ->has('reports.data', 1)
        ->where('reports.data.0.title', 'Incident Report of Emergency Response')
        ->where('reports.data.0.period', 'Oct 1 - Oct 31, 2026')
        ->where('reports.data.0.incidents', 2)
        ->where('reports.data.0.patients', 3)
        ->where('reports.data.0.resolved', 1)
        ->where('stats.total', 1)
        ->where('stats.approved', 1)
        ->where('stats.drafts', 0),
    );
});
