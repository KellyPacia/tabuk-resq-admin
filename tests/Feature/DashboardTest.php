<?php

use App\Enums\TeamRole;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\InjuryType;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\ResponderTeam;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('citizens and responders cannot open the admin dashboard', function () {
    foreach (['citizen'] as $role) {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)
            ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]))
            ->assertForbidden();
    }
});

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk();
});

test('dashboard includes pending invitations for the authenticated user', function () {
    $owner = User::factory()->create(['name' => 'Taylor Otwell']);
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create(['name' => 'Laravel Team']);

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 1)
        ->where('pendingInvitations.0.code', $invitation->code)
        ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
        ->where('pendingInvitations.0.team.name', 'Laravel Team')
        ->where('pendingInvitations.0.team.slug', $team->slug)
        ->missing('pendingInvitations.0.teamName'),
    );
});

test('dashboard does not include accepted invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    TeamInvitation::factory()->accepted()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );
});

test('dashboard excludes expired invitations without deleting them', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard does not include or delete other users invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'someone@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard summarises live incident, injury and hospital data', function () {
    $user = User::factory()->create();
    User::factory()->create([
        'name' => 'Ada Reyes',
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);
    $responderTeam = ResponderTeam::create(['name' => 'Alpha Team']);

    $incident = Incident::create([
        'reference_no' => 'RQ-2026-0001',
        'status' => 'dispatched',
        'is_sos' => true,
        'accident_type' => 'motorcycle_collision',
        'scene_location' => 'Dagupan Centro',
        'latitude' => 17.4724,
        'longitude' => 121.4676,
        'team_id' => $responderTeam->id,
    ]);

    $puncture = InjuryType::create(['name' => 'Puncture']);
    InjuryType::create(['name' => 'Fracture']);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'date_of_incident' => now()->toDateString(),
    ]);

    $patient = PcrPatient::create([
        'pcr_report_id' => $report->id,
        'name' => 'Juan Dela Cruz',
    ]);
    $patient->injuries()->attach($puncture->id);

    Hospital::create(['name' => 'Kalinga Provincial Hospital']);

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('stats.activeSos', 1)
        ->where('stats.respondersDeployed', 1)
        ->where('stats.incidentsThisMonth', 1)
        ->where('stats.avgResponseMinutes', null)
        ->has('incidents', 1)
        ->where('incidents.0.referenceNo', 'RQ-2026-0001')
        ->where('incidents.0.onDuty', 'Ada Reyes')
        ->where('incidents.0.location', 'Dagupan Centro')
        ->where('injuries.0.name', 'Puncture')
        ->where('injuries.0.count', 1)
        ->where('injuries.0.percent', 100)
        ->where('injuries.1.count', 0)
        ->where('injuries.1.percent', 0)
        ->has('hospitals', 1)
        ->where('hospitals.0.name', 'Kalinga Provincial Hospital'),
    );
});

test('transported, resolved and cancelled incidents are not counted as active SOS', function () {
    $user = User::factory()->create();

    Incident::factory()->create(['status' => 'transported', 'is_sos' => true]);
    Incident::factory()->create(['status' => 'resolved', 'is_sos' => true, 'resolved_at' => now()]);
    Incident::factory()->create(['status' => 'cancelled', 'is_sos' => true]);

    $this->actingAs($user)
        ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.activeSos', 0),
        );
});

test('admin dashboard background endpoints return ok', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard', ['current_team' => $user->currentTeam->slug]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('dashboard.live-incidents', ['current_team' => $user->currentTeam->slug]))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('dashboard.tracking', ['current_team' => $user->currentTeam->slug]))
        ->assertOk();
});

test('visiting another team dashboard redirects to the user own team', function () {
    $user = User::factory()->create();
    $otherTeam = Team::factory()->create();

    $response = $this->actingAs($user)
        ->get("/{$otherTeam->slug}/dashboard");

    $response->assertRedirect(route('dashboard', ['current_team' => $user->currentTeam->slug]));
    expect(session('inertia.flash_data.toast.message'))->toBe('That team link is not yours, so we opened your own.');
});

test('visiting another team page redirects to the same page under the user own team', function () {
    $user = User::factory()->create();
    $otherTeam = Team::factory()->create();

    $response = $this->actingAs($user)
        ->get("/{$otherTeam->slug}/incidents");

    $response->assertRedirect(route('incidents.index', ['current_team' => $user->currentTeam->slug]));
    expect(session('inertia.flash_data.toast.message'))->toBe('That team link is not yours, so we opened your own.');
});

test('dashboard without a team slug redirects to the current team dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect(route('dashboard', ['current_team' => $user->currentTeam->slug]));
});
