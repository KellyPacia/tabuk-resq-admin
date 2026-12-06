<?php

use App\Models\Incident;
use App\Models\User;

test('the administrator can dispatch an incident to a responder on duty', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $incident = Incident::factory()->create([
        'status' => 'verified',
        'assigned_user_id' => null,
    ]);

    $this->actingAs($admin)
        ->patch(route('incidents.dispatch', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]), ['assigned_user_id' => $responder->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $incident->refresh();

    expect($incident->assigned_user_id)->toBe($responder->id)
        ->and($incident->status)->toBe('dispatched')
        ->and($incident->dispatched_at)->not->toBeNull();
});

test('incidents cannot be dispatched to a responder who is off duty', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false,
    ]);

    $incident = Incident::factory()->create(['assigned_user_id' => null]);

    $this->actingAs($admin)
        ->from(route('incidents.index', ['current_team' => $admin->currentTeam->slug]))
        ->patch(route('incidents.dispatch', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]), ['assigned_user_id' => $responder->id])
        ->assertSessionHasErrors('assigned_user_id');

    expect($incident->fresh()->assigned_user_id)->toBeNull();
});

test('incidents cannot be dispatched to an administrator', function () {
    $admin = User::factory()->create();
    $otherAdmin = User::factory()->create(['on_duty' => true, 'duty_status' => 'available']);

    $incident = Incident::factory()->create(['assigned_user_id' => null]);

    $this->actingAs($admin)
        ->from(route('incidents.index', ['current_team' => $admin->currentTeam->slug]))
        ->patch(route('incidents.dispatch', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]), ['assigned_user_id' => $otherAdmin->id])
        ->assertSessionHasErrors('assigned_user_id');

    expect($incident->fresh()->assigned_user_id)->toBeNull();
});

test('the incident list shows who each report is dispatched to', function () {
    $admin = User::factory()->create();
    $responder = User::factory()->create([
        'name' => 'Ada Reyes',
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    Incident::factory()->create(['assigned_user_id' => $responder->id]);

    $this->actingAs($admin)
        ->get(route('incidents.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn ($page) => $page
            ->component('incidents/index')
            ->where('incidents.data.0.assignee', 'Ada Reyes')
            ->where('onDutyStaff.0.name', 'Ada Reyes'),
        );
});
