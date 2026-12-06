<?php

use App\Models\User;

test('a citizen can register from the app and receives a token', function () {
    config(['registration.otp_required' => false]);
    $response = $this->postJson('/api/register', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'role']])
        ->assertJsonPath('user.name', 'Maria Citizen')
        ->assertJsonPath('user.role', 'citizen');

    expect($response->json('token'))->toBeString()->not->toBeEmpty();

    $user = User::query()->where('email', 'maria@gmail.com')->firstOrFail();

    expect($user->role)->toBe('citizen')
        ->and($user->phone)->toBe('09171234567')
        ->and($user->data_privacy_consented_at)->not->toBeNull()
        ->and($user->approved_at)->not->toBeNull();
});

test('registration rejects duplicate accounts with json validation errors', function () {
    config(['registration.otp_required' => false]);
    User::factory()->create(['email' => 'taken@gmail.com', 'phone' => '09170000009']);

    $response = $this->postJson('/api/register', [
        'name' => 'Duplicate Citizen',
        'email' => 'taken@gmail.com',
        'phone' => '09170000009',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'phone']);
});

test('a responder can log in with their phone number and is returned as a responder', function () {
    config(['registration.otp_required' => false]);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'phone' => '09170000002',
        'email' => 'responder@gmail.com',
    ]);

    $response = $this->postJson('/api/login', [
        'login' => '09170000002',
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'role']])
        ->assertJsonPath('user.id', $responder->id)
        ->assertJsonPath('user.role', 'responder');

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $responder->id,
        'tokenable_type' => User::class,
    ]);
});

test('a citizen can log in with their email address', function () {
    config(['registration.otp_required' => false]);
    $citizen = User::factory()->create([
        'role' => 'citizen',
        'email' => 'citizen@gmail.com',
    ]);

    $this->postJson('/api/login', [
        'login' => 'CITIZEN@gmail.com',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('user.id', $citizen->id)
        ->assertJsonPath('user.role', 'citizen');
});

test('invalid credentials and admin accounts are rejected', function () {
    config(['registration.otp_required' => false]);
    $citizen = User::factory()->create(['role' => 'citizen', 'email' => 'citizen@gmail.com']);
    $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@gmail.com']);

    $this->postJson('/api/login', [
        'login' => 'citizen@gmail.com',
        'password' => 'wrong-password',
    ])->assertStatus(401);

    $this->postJson('/api/login', [
        'login' => 'admin@gmail.com',
        'password' => 'password',
    ])->assertStatus(403);

    expect($citizen->tokens)->toHaveCount(0)
        ->and($admin->tokens)->toHaveCount(0);
});

test('api endpoints require a bearer token', function () {
    config(['registration.otp_required' => false]);
    $this->getJson('/api/responder/alerts')->assertUnauthorized();

    $this->postJson('/api/incidents', [
        'latitude' => 17.4136,
        'longitude' => 121.4444,
        'accident_type' => 'vehicle_collision',
        'severity' => 'minor',
    ])->assertUnauthorized();
});
