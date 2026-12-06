<?php

use App\Models\PasswordResetAudit;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('guests are redirected to the login page', function () {
    $user = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->post(route('users.reset-password', [
        'current_team' => 'demo-team',
        'user' => $user->id,
    ]))->assertRedirect(route('login'));
});

test('non administrators cannot reset passwords', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $target = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->actingAs($responder)
        ->post(route('users.reset-password', [
            'current_team' => $responder->currentTeam->slug,
            'user' => $target->id,
        ]))
        ->assertForbidden();

    expect($target->refresh()->must_change_password)->toBeFalse();
});

test('an administrator can reset a responder password and see it once', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $target->createToken('mobile-app');

    $response = $this->actingAs($admin)
        ->post(route('users.reset-password', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $target->id,
        ]));

    $response->assertRedirect();
    $response->assertInertiaFlash('temporaryPassword');

    $flash = session('inertia.flash_data');
    $temporaryPassword = $flash['temporaryPassword']['password'];

    expect($temporaryPassword)->toBeString()->toHaveLength(10);

    $target->refresh();

    expect($target->must_change_password)->toBeTrue()
        ->and($target->password)->not->toBe($temporaryPassword)
        ->and(Hash::check($temporaryPassword, $target->password))->toBeTrue()
        ->and($target->tokens()->count())->toBe(0);

    $this->assertDatabaseHas('password_reset_audits', [
        'admin_id' => $admin->id,
        'user_id' => $target->id,
    ]);
});

test('an administrator can reset a citizen password from the applications page', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('users.reset-password', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]))
        ->assertRedirect();

    expect($citizen->refresh()->must_change_password)->toBeTrue();

    $audit = PasswordResetAudit::query()->firstOrFail();

    expect($audit->admin_id)->toBe($admin->id)
        ->and($audit->user_id)->toBe($citizen->id)
        ->and($audit->created_at)->not->toBeNull();
});

test('administrator accounts cannot be reset from this endpoint', function () {
    $admin = User::factory()->create();
    $otherAdmin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('users.reset-password', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $otherAdmin->id,
        ]))
        ->assertStatus(422);

    expect($otherAdmin->refresh()->must_change_password)->toBeFalse();
});

test('a citizen can log in to the app with the temporary password an administrator generated', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'none',
        'email' => 'kenrayesagalon@gmail.com',
    ]);

    $this->actingAs($admin)
        ->post(route('users.reset-password', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]))
        ->assertRedirect();

    $temporaryPassword = session('inertia.flash_data')['temporaryPassword']['password'];

    $this->postJson('/api/login', [
        'login' => 'kenrayesagalon@gmail.com',
        'password' => $temporaryPassword,
    ])->assertOk()
        ->assertJsonPath('user.id', $citizen->id)
        ->assertJsonPath('user.must_change_password', true);
});

test('the temporary password is easy to read and type on a phone', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->actingAs($admin)
        ->post(route('users.reset-password', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $citizen->id,
        ]))
        ->assertRedirect();

    $temporaryPassword = session('inertia.flash_data')['temporaryPassword']['password'];

    expect($temporaryPassword)
        ->toMatch('/^\d{10}$/')
        ->and(rawurlencode($temporaryPassword))->toBe($temporaryPassword)
        ->and(Hash::check($temporaryPassword, $citizen->refresh()->password))->toBeTrue();
});
