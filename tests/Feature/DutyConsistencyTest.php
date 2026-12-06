<?php

use App\Models\User;

test('admin toggling a responder on duty sets duty_status to available', function () {
    $admin = User::factory()->create();
    $staff = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => false, 'duty_status' => 'off_duty']);

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $staff->id,
        ]))
        ->assertRedirect();

    expect($staff->fresh()->on_duty)->toBeTrue()
        ->and($staff->fresh()->duty_status)->toBe('available');
});

test('admin toggle does not override on_mission', function () {
    $admin = User::factory()->create();
    $staff = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'on_mission']);

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $staff->id,
        ]))
        ->assertStatus(422);

    expect($staff->fresh()->on_duty)->toBeTrue()
        ->and($staff->fresh()->duty_status)->toBe('on_mission');
});