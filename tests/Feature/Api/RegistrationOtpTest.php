<?php

use App\Mail\RegistrationOtpMail;
use App\Models\RegistrationOtp;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['registration.otp_required' => true]);
});

test('request-otp validates a Philippine mobile number in accepted formats', function (string $input, string $expected) {
    Mail::fake();

    $response = $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => $input,
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertOk();

    $pending = RegistrationOtp::query()->where('email', 'maria@gmail.com')->firstOrFail();
    expect($pending->phone)->toBe($expected);
})->with([
    ['09171234567', '09171234567'],
    ['+639171234567', '09171234567'],
    ['639171234567', '09171234567'],
]);

test('request-otp rejects an invalid Philippine mobile number', function () {
    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '08171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['phone']);
});

test('request-otp requires a unique Gmail address', function () {
    User::factory()->create(['email' => 'taken@gmail.com', 'phone' => '09170000009']);

    $this->postJson('/api/register/request-otp', [
        'name' => 'Duplicate Citizen',
        'email' => 'taken@gmail.com',
        'phone' => '09170000010',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    $this->postJson('/api/register/request-otp', [
        'name' => 'Not Gmail',
        'email' => 'notgmail@example.com',
        'phone' => '09170000011',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('request-otp requires a mobile number and email to be unique', function () {
    User::factory()->create(['email' => 'taken@gmail.com', 'phone' => '09170000009']);

    $this->postJson('/api/register/request-otp', [
        'name' => 'Duplicate Citizen',
        'email' => 'taken@gmail.com',
        'phone' => '09170000009',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'phone']);
});

test('request-otp requires a name of at least two words of letters only', function (string $name) {
    $this->postJson('/api/register/request-otp', [
        'name' => $name,
        'email' => 'name@gmail.com',
        'phone' => '09170000012',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
})->with([
    ['Maria'],
    ['Maria123 Citizen'],
    ['Maria_Citizen'],
]);

test('request-otp stores a hashed OTP and emails it', function () {
    Mail::fake();

    $response = $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertOk();

    $pending = RegistrationOtp::query()->where('email', 'maria@gmail.com')->firstOrFail();
    expect($pending->otp_hash)->not->toBeEmpty();
    expect(strlen($pending->otp_hash))->toBeGreaterThan(20);

    Mail::assertSent(RegistrationOtpMail::class);
});

test('verify-otp creates the user and returns a token with email verified', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $response = $this->postJson('/api/register/verify-otp', [
        'email' => 'maria@gmail.com',
        'otp' => $code,
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'role']])
        ->assertJsonPath('user.name', 'Maria Citizen')
        ->assertJsonPath('user.role', 'citizen');

    $user = User::query()->where('email', 'maria@gmail.com')->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->phone)->toBe('09171234567');

    expect(RegistrationOtp::query()->where('email', 'maria@gmail.com')->exists())->toBeFalse();
});

test('verify-otp rejects an expired code and deletes pending data', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    RegistrationOtp::query()->where('email', 'maria@gmail.com')->update([
        'expires_at' => now()->subMinute(),
    ]);

    $this->postJson('/api/register/verify-otp', [
        'email' => 'maria@gmail.com',
        'otp' => $code,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['otp']);

    expect(RegistrationOtp::query()->where('email', 'maria@gmail.com')->exists())->toBeFalse();
});

test('verify-otp locks after five wrong attempts', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/register/verify-otp', [
            'email' => 'maria@gmail.com',
            'otp' => '000000',
        ])->assertStatus(422);
    }

    $pending = RegistrationOtp::query()->where('email', 'maria@gmail.com')->first();
    expect($pending)->not->toBeNull();
    expect($pending->locked_until)->not->toBeNull();

    $this->postJson('/api/register/verify-otp', [
        'email' => 'maria@gmail.com',
        'otp' => '000000',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['otp']);
});

test('resend-otp enforces a 60 second cooldown', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    $this->postJson('/api/register/resend-otp', [
        'email' => 'maria@gmail.com',
    ])->assertStatus(429);
});

test('resend-otp enforces a maximum of five per hour', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    RegistrationOtp::query()->where('email', 'maria@gmail.com')->update([
        'resend_count' => 5,
        'resend_window_started_at' => now(),
        'last_sent_at' => now()->subMinutes(5),
    ]);

    $this->postJson('/api/register/resend-otp', [
        'email' => 'maria@gmail.com',
    ])->assertStatus(429);
});

test('resend-otp sends a new code after the cooldown', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Maria Citizen',
        'email' => 'maria@gmail.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertOk();

    RegistrationOtp::query()->where('email', 'maria@gmail.com')->update([
        'last_sent_at' => now()->subMinutes(2),
    ]);

    $this->postJson('/api/register/resend-otp', [
        'email' => 'maria@gmail.com',
    ])->assertOk();

    Mail::assertSent(RegistrationOtpMail::class, 2);
});

test('legacy register works when OTP is disabled', function () {
    config(['registration.otp_required' => false]);

    $response = $this->postJson('/api/register', [
        'name' => 'Legacy Citizen',
        'email' => 'legacy@gmail.com',
        'phone' => '09170000099',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.role', 'citizen');

    expect(User::query()->where('email', 'legacy@gmail.com')->exists())->toBeTrue();
});

test('responder registration via OTP keeps the account pending until approval', function () {
    Mail::fake();

    $this->postJson('/api/register/request-otp', [
        'name' => 'Nico Applicant',
        'email' => 'nico@gmail.com',
        'phone' => '09170000077',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'responder',
        'responder_id_number' => 'KAL-2026-0042',
        'responder_agency' => 'Kalinga Provincial Rescue',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $this->postJson('/api/register/verify-otp', [
        'email' => 'nico@gmail.com',
        'otp' => $code,
    ])->assertCreated()
        ->assertJsonPath('user.role', 'citizen')
        ->assertJsonPath('user.responder_status', 'pending');

    $user = User::query()->where('email', 'nico@gmail.com')->firstOrFail();
    expect($user->role)->toBe('citizen')
        ->and($user->responder_status)->toBe('pending')
        ->and($user->responder_id_number)->toBe('KAL-2026-0042')
        ->and($user->responder_agency)->toBe('Kalinga Provincial Rescue')
        ->and($user->email_verified_at)->not->toBeNull();
});

test('responder registration requires an id number and agency', function () {
    $this->postJson('/api/register/request-otp', [
        'name' => 'Incomplete Applicant',
        'email' => 'incomplete@gmail.com',
        'phone' => '09170000078',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'responder',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['responder_id_number', 'responder_agency']);
});

test('responder registration requires responder_id_number of at least 4 characters', function () {
    $this->postJson('/api/register/request-otp', [
        'name' => 'Short Id Applicant',
        'email' => 'shortid@gmail.com',
        'phone' => '09170000079',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'responder',
        'responder_id_number' => 'ABC',
        'responder_agency' => 'Kalinga Provincial Rescue',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['responder_id_number']);
});

test('registration cannot request an admin or dispatcher role', function (string $role) {
    $this->postJson('/api/register/request-otp', [
        'name' => 'Escalation Attempt',
        'email' => 'escalation-'.$role.'@gmail.com',
        'phone' => '09170000080',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => $role,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['role']);

    expect(User::query()->where('email', 'escalation-'.$role.'@gmail.com')->exists())->toBeFalse();
})->with(['admin']);

test('resend-otp returns 404-ish validation when no pending registration exists', function () {
    $this->postJson('/api/register/resend-otp', [
        'email' => 'missing@gmail.com',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});
