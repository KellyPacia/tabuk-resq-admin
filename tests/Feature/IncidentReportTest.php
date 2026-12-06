<?php

use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('incidents.index', ['current_team' => 'demo-team']));

    $response->assertRedirect(route('login'));
});

test('incident reports page lists reports from the database', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0101',
        'status' => 'resolved',
        'reported_at' => now()->subDay(),
    ]);

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0102',
        'status' => 'dispatched',
        'reported_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->get(route('incidents.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('incidents/index')
        ->has('incidents.data', 2)
        ->where('incidents.data.0.referenceNo', 'RQ-2026-0102')
        ->where('incidents.data.1.referenceNo', 'RQ-2026-0101')
        ->where('stats.total', 2)
        ->where('stats.active', 1)
        ->where('stats.resolved', 1),
    );
});

test('incident times are sent as Philippine ISO timestamps', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0103',
        'reported_at' => Carbon::parse('2026-12-04 12:21:00', 'Asia/Manila'),
    ]);

    expect(config('app.timezone'))->toBe('Asia/Manila');

    $this->actingAs($user)
        ->get(route('incidents.index', ['current_team' => $user->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('incidents.data.0.reportedAt', '2026-12-04T12:21:00+08:00'),
        );
});

test('incident reports are paginated', function () {
    $user = User::factory()->create();

    Incident::factory()->count(18)->create();

    $response = $this->actingAs($user)
        ->get(route('incidents.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('incidents.data', 15)
        ->where('incidents.total', 18)
        ->where('incidents.last_page', 2),
    );
});

test('incident reports can be filtered by status and by search term', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0201',
        'status' => 'resolved',
        'scene_location' => 'Bulanao Road',
    ]);

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0202',
        'status' => 'new',
        'scene_location' => 'Dagupan Centro',
    ]);

    $this->actingAs($user)
        ->get(route('incidents.index', ['current_team' => $user->currentTeam->slug, 'status' => 'new']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('incidents.data', 1)
            ->where('incidents.data.0.referenceNo', 'RQ-2026-0202'),
        );

    $this->actingAs($user)
        ->get(route('incidents.index', ['current_team' => $user->currentTeam->slug, 'search' => 'bulanao']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('incidents.data', 1)
            ->where('incidents.data.0.referenceNo', 'RQ-2026-0201'),
        );
});
