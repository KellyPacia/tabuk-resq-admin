<?php

use App\Models\User;
use App\Models\UserChangeAudit;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login', function () {
    $this->get(route('users.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('non-admins cannot access users and roles', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->actingAs($citizen)
        ->get(route('users.index', ['current_team' => $citizen->currentTeam->slug]))
        ->assertForbidden();
});

test('admins can list users with search and role filter', function () {
    $admin = User::factory()->create();

    User::factory()->create(['name' => 'Alice Citizen', 'role' => 'citizen', 'email' => 'alice@example.com']);
    User::factory()->create(['name' => 'Bob Dispatcher', 'role' => 'citizen', 'responder_status' => 'approved', 'email' => 'bob@example.com']);

    $response = $this->actingAs($admin)
        ->get(route('users.index', [
            'current_team' => $admin->currentTeam->slug,
            'search' => 'Alice',
            'role' => 'citizen',
        ]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/index')
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Alice Citizen')
            ->where('filters.search', 'Alice')
            ->where('filters.role', 'citizen'));
});

test('admin can deactivate and reactivate a user', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create(['role' => 'citizen', 'is_active' => true]);

    $this->actingAs($admin)
        ->patch(route('users.update-active', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]), ['is_active' => false])
        ->assertRedirect();

    $citizen->refresh();
    expect($citizen->is_active)->toBeFalse();

    expect(UserChangeAudit::query()
        ->where('target_id', $citizen->id)
        ->where('action', 'deactivated')
        ->exists())->toBeTrue();

    $this->actingAs($admin)
        ->patch(route('users.update-active', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]), ['is_active' => true])
        ->assertRedirect();

    $citizen->refresh();
    expect($citizen->is_active)->toBeTrue();
});

test('admin can change a user role and it is audited', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->actingAs($admin)
        ->patch(route('users.update-role', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]), ['role' => 'admin'])
        ->assertRedirect();

    $citizen->refresh();
    expect($citizen->role)->toBe('admin')
        ->and($citizen->responder_status)->toBe('none');

    expect(UserChangeAudit::query()
        ->where('target_id', $citizen->id)
        ->where('action', 'role_changed')
        ->where('from_value', 'citizen')
        ->where('to_value', 'admin')
        ->exists())->toBeTrue();
});

test('admin cannot deactivate their own account', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->patch(route('users.update-active', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $admin->id,
        ]), ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    $admin->refresh();
    expect($admin->is_active)->toBeTrue();
});

test('admin cannot change their own role', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->patch(route('users.update-role', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $admin->id,
        ]), ['role' => 'citizen'])
        ->assertSessionHasErrors('role');

    $admin->refresh();
    expect($admin->role)->toBe('admin');
});
