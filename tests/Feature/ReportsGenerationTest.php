<?php

use App\Models\Incident;
use App\Models\MonthlyReport;
use App\Models\User;

test('guests cannot generate reports', function () {
    $this->post(route('reports.generate', ['current_team' => 'demo-team']), [
        'type' => 'monthly',
        'month' => 1,
        'year' => 2026,
    ])->assertRedirect(route('login'));
});

test('an admin can generate a monthly report and it is saved', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'status' => 'resolved',
        'patients_count' => 2,
        'reported_at' => '2026-03-12 09:00:00',
        'accident_type' => 'motorcycle_collision',
        'severity' => 'minor',
    ]);

    $response = $this->actingAs($user)->post(route('reports.generate', ['current_team' => $user->currentTeam->slug]), [
        'type' => 'monthly',
        'month' => 3,
        'year' => 2026,
    ]);

    $report = MonthlyReport::query()->firstOrFail();
    $response->assertRedirect(route('reports.show', ['current_team' => $user->currentTeam->slug, 'report' => $report->id]));

    expect($report->report_type)->toBe('monthly')
        ->and($report->title)->toContain('March 2026');

    $this->assertDatabaseHas('print_export_audits', [
        'user_id' => $user->id,
        'action' => 'generate',
        'resource_type' => 'report',
    ]);
});

test('an admin can generate an annual report', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('reports.generate', ['current_team' => $user->currentTeam->slug]), [
        'type' => 'annual',
        'year' => 2026,
    ])->assertRedirect();

    expect(MonthlyReport::query()->where('report_type', 'annual')->count())->toBe(1);
});

test('report preview page renders', function () {
    $user = User::factory()->create();
    $report = MonthlyReport::create([
        'title' => 'Monthly Report - March 2026',
        'report_type' => 'monthly',
        'period_start' => '2026-03-01',
        'period_end' => '2026-03-31',
        'prepared_by' => $user->name,
        'generated_by' => $user->id,
        'status' => 'draft',
    ]);

    $this->actingAs($user)
        ->get(route('reports.show', ['current_team' => $user->currentTeam->slug, 'report' => $report->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('reports/show'));
});

test('report print and pdf endpoints respond', function () {
    $user = User::factory()->create();
    $report = MonthlyReport::create([
        'title' => 'Monthly Report - March 2026',
        'report_type' => 'monthly',
        'period_start' => '2026-03-01',
        'period_end' => '2026-03-31',
        'status' => 'draft',
    ]);

    $this->actingAs($user)
        ->get(route('reports.print', ['current_team' => $user->currentTeam->slug, 'report' => $report->id]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('reports.pdf', ['current_team' => $user->currentTeam->slug, 'report' => $report->id]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('reports.excel', ['current_team' => $user->currentTeam->slug, 'report' => $report->id]))
        ->assertOk();
});

test('incident pcr print and pdf endpoints respond', function () {
    $user = User::factory()->create();
    $incident = Incident::factory()->create();

    $this->actingAs($user)
        ->get(route('incidents.pcr.print', ['current_team' => $user->currentTeam->slug, 'incident' => $incident->id]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('incidents.pcr.pdf', ['current_team' => $user->currentTeam->slug, 'incident' => $incident->id]))
        ->assertOk();
});

test('incident report print and pdf endpoints respond', function () {
    $user = User::factory()->create();
    $incident = Incident::factory()->create();

    $this->actingAs($user)
        ->get(route('incidents.report.print', ['current_team' => $user->currentTeam->slug, 'incident' => $incident->id]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('incidents.report.pdf', ['current_team' => $user->currentTeam->slug, 'incident' => $incident->id]))
        ->assertOk();
});

test('incidents export responds as csv and xlsx', function () {
    $user = User::factory()->create();
    Incident::factory()->create();

    $this->actingAs($user)
        ->get(route('incidents.export', ['current_team' => $user->currentTeam->slug, 'format' => 'csv']))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('incidents.export', ['current_team' => $user->currentTeam->slug, 'format' => 'xlsx']))
        ->assertOk();
});
