<?php

use App\Mail\RegistrationOtpMail;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

test('forgot password returns the same generic message for a known email', function () {
    $user = User::factory()->create([
        'role' => 'citizen',
        'email' => 'citizen@gmail.com',
        'is_active' => true,
    ]);

    $response = $this->postJson('/api/password/forgot', [
        'email' => 'citizen@gmail.com',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'If the email is registered, a code was sent.');

    Mail::assertSent(RegistrationOtpMail::class);
    expect(PasswordResetOtp::query()->where('email', 'citizen@gmail.com')->exists())->toBeTrue();
});

test('forgot password returns the same generic message for an unknown email', function () {
    $knownResponse = null;

    $user = User::factory()->create([
        'role' => 'citizen',
        'email' => 'known@gmail.com',
        'is_active' => true,
    ]);

    $knownResponse = $this->postJson('/api/password/forgot', [
        'email' => 'known@gmail.com',
    ])->json();

    Mail::fake();

    $unknownResponse = $this->postJson('/api/password/forgot', [
        'email' => 'unknown@gmail.com',
    ]);

    $unknownResponse->assertOk()
        ->assertJsonPath('message', 'If the email is registered, a code was sent.');

    Mail::assertNothingSent();
    expect(PasswordResetOtp::query()->where('email', 'unknown@gmail.com')->exists())->toBeFalse();
});

test('forgot password enforces a 60 second cooldown per email', function () {
    User::factory()->create([
        'role' => 'citizen',
        'email' => 'cooldown@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'cooldown@gmail.com',
    ])->assertOk();

    $this->postJson('/api/password/forgot', [
        'email' => 'cooldown@gmail.com',
    ])->assertStatus(429);
});

test('a user can reset their password with a valid code', function () {
    Mail::fake();

    $user = User::factory()->create([
        'role' => 'citizen',
        'email' => 'reset@gmail.com',
        'is_active' => true,
    ]);
    $user->createToken('mobile-app');

    $this->postJson('/api/password/forgot', [
        'email' => 'reset@gmail.com',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $response = $this->postJson('/api/password/reset', [
        'email' => 'reset@gmail.com',
        'otp' => $code,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertOk();

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('newpassword123', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(PasswordResetOtp::query()->where('email', 'reset@gmail.com')->exists())->toBeFalse();

    $this->assertDatabaseHas('password_reset_audits', [
        'user_id' => $user->id,
    ]);
});

test('reset password rejects a wrong code', function () {
    Mail::fake();

    User::factory()->create([
        'role' => 'citizen',
        'email' => 'wrong@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'wrong@gmail.com',
    ])->assertOk();

    $this->postJson('/api/password/reset', [
        'email' => 'wrong@gmail.com',
        'otp' => '000000',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['otp']);
});

test('reset password rejects an expired code and deletes it', function () {
    Mail::fake();

    User::factory()->create([
        'role' => 'citizen',
        'email' => 'expired@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'expired@gmail.com',
    ])->assertOk();

    PasswordResetOtp::query()->where('email', 'expired@gmail.com')->update([
        'expires_at' => now()->subMinute(),
    ]);

    $code = '000000';

    $this->postJson('/api/password/reset', [
        'email' => 'expired@gmail.com',
        'otp' => $code,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['otp']);

    expect(PasswordResetOtp::query()->where('email', 'expired@gmail.com')->exists())->toBeFalse();
});

test('reset password locks the code after five wrong attempts', function () {
    Mail::fake();

    User::factory()->create([
        'role' => 'citizen',
        'email' => 'lock@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'lock@gmail.com',
    ])->assertOk();

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/password/reset', [
            'email' => 'lock@gmail.com',
            'otp' => '000000',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(422);
    }

    $pending = PasswordResetOtp::query()->where('email', 'lock@gmail.com')->first();
    expect($pending)->not->toBeNull()
        ->and($pending->locked_until)->not->toBeNull();

    $this->postJson('/api/password/reset', [
        'email' => 'lock@gmail.com',
        'otp' => '000000',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['otp']);
});

test('reset password requires a minimum 8 character password', function () {
    Mail::fake();

    User::factory()->create([
        'role' => 'citizen',
        'email' => 'minpass@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'minpass@gmail.com',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $this->postJson('/api/password/reset', [
        'email' => 'minpass@gmail.com',
        'otp' => $code,
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['password']);
});

test('the new password works for login after reset', function () {
    Mail::fake();

    $user = User::factory()->create([
        'role' => 'citizen',
        'email' => 'login@gmail.com',
        'is_active' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'email' => 'login@gmail.com',
    ])->assertOk();

    $code = null;
    Mail::assertSent(RegistrationOtpMail::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $this->postJson('/api/password/reset', [
        'email' => 'login@gmail.com',
        'otp' => $code,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertOk();

    $this->postJson('/api/login', [
        'login' => 'login@gmail.com',
        'password' => 'newpassword123',
    ])->assertOk()
        ->assertJsonPath('user.id', $user->id);
});
