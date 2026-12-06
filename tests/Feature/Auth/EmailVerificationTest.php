<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('unverified users can reach the dashboard', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
});

test('unverified users can reach the settings pages', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('appearance.edit'));

    $response->assertOk();
});

test('email verification routes are no longer registered', function () {
    expect(Route::has('verification.notice'))->toBeFalse()
        ->and(Route::has('verification.send'))->toBeFalse()
        ->and(Route::has('verification.verify'))->toBeFalse();
});
