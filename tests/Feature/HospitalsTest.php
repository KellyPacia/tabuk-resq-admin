<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('hospitals.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the hospital table lists the dispatch directory with its map details', function () {
    $user = User::factory()->create();

    Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'address' => 'Purok 6, Bulanao, Kalinga-Cagayan Road',
        'phone' => '09996138625',
        'latitude' => 17.4098220,
        'longitude' => 121.4399666,
        'is_active' => true,
        'is_verified' => true,
        'source' => Hospital::SOURCE_MANUAL,
    ]);

    Hospital::create([
        'name' => 'Holy Trinity Hospital of Tabuk City',
        'is_active' => false,
        'is_verified' => false,
        'source' => Hospital::SOURCE_OSM,
        'osm_id' => 'node/555',
    ]);

    $response = $this->actingAs($user)
        ->get(route('hospitals.index', ['current_team' => $user->currentTeam->slug]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('hospitals/index')
        ->has('hospitals.data', 2)
        ->where('hospitals.data.0.name', 'Holy Trinity Hospital of Tabuk City')
        ->where('hospitals.data.0.isActive', false)
        ->where('hospitals.data.0.isVerified', false)
        ->where('hospitals.data.0.source', 'osm')
        ->where('hospitals.data.1.name', 'Kalinga Provincial Hospital')
        ->where('hospitals.data.1.isActive', true)
        ->where('hospitals.data.1.latitude', 17.409822)
        ->where('stats.total', 2)
        ->where('stats.active', 1)
        ->where('stats.verified', 1)
        ->where('stats.imported', 1),
    );

    $filtered = $this->actingAs($user)
        ->get(route('hospitals.index', [
            'current_team' => $user->currentTeam->slug,
            'status' => 'inactive',
        ]));

    $filtered->assertInertia(fn (Assert $page) => $page
        ->has('hospitals.data', 1)
        ->where('hospitals.data.0.name', 'Holy Trinity Hospital of Tabuk City'),
    );
});

test('an administrator can add and edit a hospital', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam->slug;

    $this->actingAs($user)
        ->post(route('hospitals.store', ['current_team' => $team]), [
            'name' => 'Almora General Hospital',
            'address' => 'Silao Street, Purok 4, Bulanao',
            'phone' => '09996963027',
            'latitude' => 17.4163311,
            'longitude' => 121.4422227,
        ])
        ->assertRedirect();

    $hospital = Hospital::query()->where('name', 'Almora General Hospital')->firstOrFail();

    expect($hospital->is_active)->toBeTrue()
        ->and($hospital->is_verified)->toBeTrue()
        ->and($hospital->source)->toBe(Hospital::SOURCE_MANUAL)
        ->and($hospital->latitude)->toBe(17.4163311);

    $this->actingAs($user)
        ->patch(route('hospitals.update', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]), [
            'name' => 'Almora General Hospital Inc.',
            'address' => 'Silao Street, Purok 4, Bulanao',
            'phone' => '09996963028',
        ])
        ->assertRedirect();

    $hospital->refresh();

    expect($hospital->name)->toBe('Almora General Hospital Inc.')
        ->and($hospital->phone)->toBe('09996963028');
});

test('an administrator can deactivate, reactivate and verify a hospital', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam->slug;

    $hospital = Hospital::factory()->fromOsm('node/900')->inactive()->create();

    $this->actingAs($user)
        ->patch(route('hospitals.toggle-active', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]))
        ->assertRedirect();

    expect($hospital->refresh()->is_active)->toBeTrue();

    $this->actingAs($user)
        ->patch(route('hospitals.verify', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]))
        ->assertRedirect();

    expect($hospital->refresh()->is_verified)->toBeTrue();

    $this->actingAs($user)
        ->patch(route('hospitals.toggle-active', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]))
        ->assertRedirect();

    expect($hospital->refresh()->is_active)->toBeFalse();
});

test('a hospital needs a name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('hospitals.store', ['current_team' => $user->currentTeam->slug]), [
            'name' => '',
        ])
        ->assertSessionHasErrors(['name']);

    expect(Hospital::query()->count())->toBe(0);
});

test('a hospital outside Tabuk City is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('hospitals.store', ['current_team' => $user->currentTeam->slug]), [
            'name' => 'Far Away Hospital',
            'latitude' => 17.5600,
            'longitude' => 121.3400,
        ])
        ->assertSessionHasErrors(['latitude', 'longitude']);

    expect(Hospital::query()->count())->toBe(0);
});

test('an administrator can delete an unreferenced hospital', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam->slug;

    $hospital = Hospital::factory()->create();

    $this->actingAs($user)
        ->delete(route('hospitals.destroy', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]))
        ->assertRedirect();

    expect(Hospital::query()->find($hospital->id))->toBeNull();
});

test('a hospital referenced by an incident cannot be deleted', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam->slug;

    $hospital = Hospital::factory()->create();
    Incident::factory()->create(['hospital_id' => $hospital->id]);

    $this->actingAs($user)
        ->delete(route('hospitals.destroy', [
            'current_team' => $team,
            'hospital' => $hospital->id,
        ]))
        ->assertRedirect();

    expect(Hospital::query()->find($hospital->id))->not->toBeNull();
});
