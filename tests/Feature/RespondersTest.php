<?php

use App\Models\Incident;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('responders.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the responder table lists responders but never administrators', function () {
    $admin = User::factory()->create();
    $ada = User::factory()->create([
        'name' => 'Ada Reyes',
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);
    $ben = User::factory()->create([
        'name' => 'Ben Cruz',
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    User::factory()->create(['name' => 'Admin Only']);

    Incident::factory()->count(3)->create(['reporter_id' => $ada->id]);
    Incident::factory()->create([
        'reporter_id' => $ben->id,
        'verified_by' => $ada->id,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('responders.index', ['current_team' => $admin->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('responders/index')
        ->has('responders.data', 2)
        ->where('responders.data.0.name', 'Ada Reyes')
        ->where('responders.data.0.reportsFiled', 3)
        ->where('responders.data.0.verified', 1)
        ->where('responders.data.1.name', 'Ben Cruz')
        ->where('responders.data.1.reportsFiled', 1)
        ->where('stats.total', 2),
    );
});
