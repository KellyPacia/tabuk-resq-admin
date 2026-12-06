<?php

use App\Models\User;

test('guests are sent to the login page from the site root', function () {
    $this->get('/')->assertRedirect(route('login'));
});

test('authenticated users are sent to their team dashboard from the site root', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect(route('dashboard', ['current_team' => $user->currentTeam->slug]));
});
