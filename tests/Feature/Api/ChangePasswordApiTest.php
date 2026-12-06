<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('the login response includes the must change password flag', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'email' => 'citizen@example.com',
        'must_change_password' => true,
    ]);

    $this->postJson('/api/login', [
        'login' => 'citizen@example.com',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('user.must_change_password', true);
});

test('a user can change their password with the current password', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'must_change_password' => true,
    ]);

    $token = $user->createToken('api-test')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertOk()
        ->assertJsonPath('user.must_change_password', false);

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('new-password-123', $user->password))->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse();
});

test('the current password must be correct', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'must_change_password' => true,
    ]);

    $token = $user->createToken('api-test')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/change-password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['current_password']);

    expect($user->refresh()->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('the new password must be at least eight characters', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'must_change_password' => true,
    ]);

    $token = $user->createToken('api-test')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password']);

    expect($user->refresh()->must_change_password)->toBeTrue();
});

test('a new password must be confirmed', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'must_change_password' => true,
    ]);

    $token = $user->createToken('api-test')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password']);

    expect($user->refresh()->must_change_password)->toBeTrue();
});

test('the change password endpoint requires authentication', function () {
    $this->postJson('/api/change-password', [
        'current_password' => 'password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnauthorized();
});
