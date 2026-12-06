<?php

use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

test('registration never keeps a session for a pending administrator', function () {
    User::factory()->create(['role' => 'admin']);

    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'new-staff@example.com',
        'phone' => '0917 123 4567',
        'password' => 'password',
        'password_confirmation' => 'password',
        'data_privacy_consent' => '1',
    ])->assertRedirect(route('login'));

    $this->assertGuest();
});
