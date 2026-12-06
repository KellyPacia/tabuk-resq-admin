<?php

use App\Models\Incident;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('analytics.incident-trends', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the trend table groups incidents by month', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'reported_at' => '2026-09-10 09:00:00',
        'status' => 'resolved',
        'is_sos' => true,
        'patients_count' => 2,
        'accident_type' => 'motorcycle_collision',
    ]);

    Incident::factory()->create([
        'reported_at' => '2026-09-22 15:00:00',
        'status' => 'resolved',
        'is_sos' => false,
        'patients_count' => 1,
    ]);

    Incident::factory()->create([
        'reported_at' => '2026-10-02 11:00:00',
        'status' => 'new',
        'is_sos' => false,
        'patients_count' => 1,
        'accident_type' => 'pedestrian_hit',
    ]);

    $response = $this->actingAs($user)
        ->get(route('analytics.incident-trends', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('incident-trends/index')
        ->has('months', 2)
        ->where('months.0.period', 'October 2026')
        ->where('months.0.total', 1)
        ->where('months.0.topAccidentType', 'Pedestrian hit')
        ->where('months.1.period', 'September 2026')
        ->where('months.1.total', 2)
        ->where('months.1.resolved', 2)
        ->where('months.1.sos', 1)
        ->where('months.1.patients', 3)
        ->where('stats.total', 3)
        ->where('stats.resolved', 2)
        ->where('stats.busiestMonth', 'September 2026'),
    );

    $filtered = $this->actingAs($user)
        ->get(route('analytics.incident-trends', [
            'current_team' => $user->currentTeam->slug,
            'year' => '2026',
        ]));

    $filtered->assertInertia(fn (Assert $page) => $page->has('months', 2));
});
