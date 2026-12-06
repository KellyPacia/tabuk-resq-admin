<?php

use App\Models\Incident;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('responder-applications.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('non administrators cannot review applications', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->actingAs($responder)
        ->get(route('responder-applications.index', ['current_team' => $responder->currentTeam->slug]))
        ->assertForbidden();
});

test('the applications table lists applicants and counts the pending ones', function () {
    $admin = User::factory()->create();

    User::factory()->create([
        'name' => 'Pending Applicant',
        'role' => 'citizen',
        'responder_status' => 'pending',
        'responder_id_number' => 'KAL-2026-0042',
        'responder_agency' => 'Kalinga Provincial Rescue',
    ]);

    User::factory()->create([
        'name' => 'Approved Responder',
        'role' => 'citizen',
        'responder_status' => 'approved',
    ]);

    User::factory()->create([
        'name' => 'Plain Citizen',
        'role' => 'citizen',
        'responder_status' => 'none',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('responder-applications.index', ['current_team' => $admin->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('responder-applications/index')
        ->has('applications.data', 2)
        ->where('applications.data.0.name', 'Pending Applicant')
        ->where('applications.data.0.status', 'pending')
        ->where('applications.data.0.responderIdNumber', 'KAL-2026-0042')
        ->where('applications.data.1.status', 'approved')
        ->where('stats.pending', 1)
        ->where('stats.approved', 1)
        ->where('stats.rejected', 0)
        ->where('pendingResponderApplications', 1),
    );
});

test('approving an applicant makes them an approved responder', function () {
    $admin = User::factory()->create();
    $applicant = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'pending',
        'responder_id_number' => 'KAL-2026-0042',
        'responder_agency' => 'Kalinga Provincial Rescue',
    ]);

    $this->actingAs($admin)
        ->patch(route('responder-applications.approve', [
            'current_team' => $admin->currentTeam->slug,
            'applicant' => $applicant->id,
        ]))
        ->assertRedirect();

    $applicant->refresh();

    expect($applicant->role)->toBe('responder')
        ->and($applicant->responder_status)->toBe('approved')
        ->and($applicant->on_duty)->toBeFalse()
        ->and($applicant->responder_reviewed_by)->toBe($admin->id)
        ->and($applicant->responder_reviewed_at)->not->toBeNull()
        ->and($applicant->isApprovedResponder())->toBeTrue();
});

test('rejecting an applicant requires and stores a reason', function () {
    $admin = User::factory()->create();
    $applicant = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'pending',
    ]);

    $url = route('responder-applications.reject', [
        'current_team' => $admin->currentTeam->slug,
        'applicant' => $applicant->id,
    ]);

    $this->actingAs($admin)->patch($url, [])->assertSessionHasErrors('reason');

    $this->actingAs($admin)
        ->patch($url, ['reason' => 'ID number could not be verified.'])
        ->assertRedirect();

    $applicant->refresh();

    expect($applicant->responder_status)->toBe('rejected')
        ->and($applicant->responder_reject_reason)->toBe('ID number could not be verified.')
        ->and($applicant->role)->toBe('citizen')
        ->and($applicant->isApprovedResponder())->toBeFalse();
});

test('revoking an approved responder removes the team role and their api tokens', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $responder->createToken('mobile-app');

    $this->actingAs($admin)
        ->patch(route('responder-applications.revoke', [
            'current_team' => $admin->currentTeam->slug,
            'applicant' => $responder->id,
        ]))
        ->assertRedirect();

    $responder->refresh();

    expect($responder->role)->toBe('citizen')
        ->and($responder->responder_status)->toBe('rejected')
        ->and($responder->isApprovedResponder())->toBeFalse()
        ->and($responder->tokens()->count())->toBe(0);
});

test('only approved responders who are on duty can be dispatched', function () {
    $admin = User::factory()->create();

    $approved = User::factory()->create([
        'name' => 'Approved Responder',
        'role' => 'citizen',
        'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $pending = User::factory()->create([
        'name' => 'Pending Applicant',
        'role' => 'citizen',
        'responder_status' => 'pending',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $this->actingAs($admin)
        ->get(route('incidents.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('onDutyStaff', 1)
            ->where('onDutyStaff.0.name', 'Approved Responder')
            ->where('onDutyStaff.0.id', $approved->id),
        );

    $incident = Incident::factory()->create(['status' => 'new']);

    $this->actingAs($admin)
        ->patch(route('incidents.dispatch', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]), ['assigned_user_id' => $pending->id])
        ->assertSessionHasErrors('assigned_user_id');

    expect($incident->refresh()->assigned_user_id)->toBeNull();
});
