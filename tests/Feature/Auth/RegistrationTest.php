<?php

use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

test('the registration page can be rendered', function () {
    $this->get('/register')->assertOk();
});

test('registration creates a pending administrator without a session', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '0917 123 4567',
        'password' => 'password',
        'password_confirmation' => 'password',
        'data_privacy_consent' => '1',
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', 'Your request was sent. An existing administrator must approve your account before you can log in.');

    $user = User::where('email', 'test@example.com')->firstOrFail();

    expect($user->role)->toBe('admin')
        ->and($user->admin_status)->toBe(User::ADMIN_STATUS_PENDING)
        ->and($user->is_active)->toBeTrue()
        ->and($user->approved_at)->toBeNull()
        ->and($user->requested_at)->not->toBeNull();

    $this->assertGuest();
});
