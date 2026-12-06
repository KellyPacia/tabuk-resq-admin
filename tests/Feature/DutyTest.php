<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('duty.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('non administrators cannot use the system', function () {
    $dispatcher = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->actingAs($dispatcher)
        ->get(route('dashboard'))
        ->assertForbidden();
});

test('the duty roster lists responders but never administrators', function () {
    $admin = User::factory()->create(['name' => 'Ada Reyes', 'on_duty' => true, 'duty_status' => 'available']);
    User::factory()->create([
        'name' => 'Ben Cruz',
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
        'duty_started_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->get(route('duty.index', ['current_team' => $admin->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('duty/index')
        ->has('staff.data', 1)
        ->where('staff.data.0.name', 'Ben Cruz')
        ->where('staff.data.0.onDuty', true)
        ->where('stats.total', 1)
        ->where('stats.onDuty', 1)
        ->where('stats.offDuty', 0),
    );
});

test('the duty roster sends on-duty times as Philippine ISO timestamps', function () {
    $admin = User::factory()->create();
    User::factory()->create([
        'name' => 'Ben Cruz',
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
        'duty_started_at' => Carbon::parse('2026-12-04 12:21:00', 'Asia/Manila'),
    ]);

    $this->actingAs($admin)
        ->get(route('duty.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('duty/index')
            ->where('staff.data.0.dutyStartedAt', '2026-12-04T12:21:00+08:00'),
        );
});

test('duty status can be toggled on and off', function () {
    $admin = User::factory()->create();
    $staff = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => false]);

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $staff->id,
        ]))
        ->assertRedirect();

    expect($staff->fresh()->on_duty)->toBeTrue()
        ->and($staff->fresh()->duty_started_at)->not->toBeNull();

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $staff->id,
        ]))
        ->assertRedirect();

    expect($staff->fresh()->on_duty)->toBeFalse()
        ->and($staff->fresh()->duty_started_at)->toBeNull();
});

test('administrators cannot be placed on duty', function () {
    $admin = User::factory()->create(['name' => 'Ada Reyes']);
    $otherAdmin = User::factory()->create(['name' => 'Ben Cruz']);

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $otherAdmin->id,
        ]))
        ->assertForbidden();

    expect($otherAdmin->fresh()->on_duty)->toBeFalse();
});
