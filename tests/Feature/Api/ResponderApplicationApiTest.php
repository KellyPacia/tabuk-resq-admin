<?php

use App\Models\User;

function applicationToken(User $user): string
{
    return $user->createToken('application-test')->plainTextToken;
}

test('registering as a responder files a pending application and keeps the citizen role', function () {
    config(['registration.otp_required' => false]);
    $response = $this->postJson('/api/register', [
        'name' => 'Nico Applicant',
        'email' => 'nico@gmail.com',
        'phone' => '09170000077',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'responder',
        'responder_id_number' => 'KAL-2026-0042',
        'responder_agency' => 'Kalinga Provincial Rescue',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.role', 'citizen')
        ->assertJsonPath('user.responder_status', 'pending')
        ->assertJsonPath('user.email', 'nico@gmail.com');

    $user = User::query()->where('email', 'nico@gmail.com')->firstOrFail();

    expect($user->role)->toBe('citizen')
        ->and($user->responder_status)->toBe('pending')
        ->and($user->responder_id_number)->toBe('KAL-2026-0042')
        ->and($user->responder_agency)->toBe('Kalinga Provincial Rescue');

    $this->withHeader('Authorization', 'Bearer '.(string) $response->json('token'))
        ->getJson('/api/responder/alerts')
        ->assertForbidden();
});

test('a responder application requires an id number and agency', function () {
    config(['registration.otp_required' => false]);
    $this->postJson('/api/register', [
        'name' => 'Incomplete Applicant',
        'email' => 'incomplete@gmail.com',
        'phone' => '09170000078',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'responder',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['responder_id_number', 'responder_agency']);
});

test('registration cannot request an admin or dispatcher role', function (string $role) {
    config(['registration.otp_required' => false]);
    $this->postJson('/api/register', [
        'name' => 'Escalation Attempt',
        'email' => 'escalation-'.$role.'@gmail.com',
        'phone' => '09170000079',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => $role,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['role']);

    expect(User::query()->where('email', 'escalation-'.$role.'@gmail.com')->exists())->toBeFalse();
})->with(['admin']);

test('an approved responder logs in as a responder and can reach responder endpoints', function () {
    config(['registration.otp_required' => false]);
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'approved',
        'email' => 'approved@gmail.com',
    ]);

    $response = $this->postJson('/api/login', [
        'login' => 'approved@gmail.com',
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonPath('user.role', 'responder')
        ->assertJsonPath('user.responder_status', 'approved')
        ->assertJsonStructure(['user' => ['id', 'name', 'email', 'phone', 'role', 'responder_status']]);

    $this->withHeader('Authorization', 'Bearer '.(string) $response->json('token'))
        ->getJson('/api/responder/alerts')
        ->assertOk();
});

test('an unapproved dispatcher is refused by responder endpoints', function () {
    config(['registration.otp_required' => false]);
    $responder = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'pending',
    ]);

    $this->withHeader('Authorization', 'Bearer '.applicationToken($responder))
        ->getJson('/api/responder/alerts')
        ->assertForbidden();

    $this->withHeader('Authorization', 'Bearer '.applicationToken($responder))
        ->patchJson('/api/responder/duty', ['duty_status' => 'available'])
        ->assertForbidden();

    expect($responder->apiRole())->toBe('citizen');
});

test('me returns the signed in applicant with their approval status', function () {
    config(['registration.otp_required' => false]);
    $applicant = User::factory()->create([
        'role' => 'citizen',
        'responder_status' => 'pending',
        'email' => 'pending@gmail.com',
    ]);

    $this->getJson('/api/me')->assertUnauthorized();

    $this->withHeader('Authorization', 'Bearer '.applicationToken($applicant))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.id', $applicant->id)
        ->assertJsonPath('user.role', 'citizen')
        ->assertJsonPath('user.responder_status', 'pending')
        ->assertJsonPath('user.duty_status', $applicant->fresh()->duty_status)
        ->assertJsonPath('user.on_duty', $applicant->fresh()->on_duty);
});
