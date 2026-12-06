<?php

use App\Models\Barangay;
use App\Models\Incident;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('incidents.create', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('the new report form lists the barangays and latest reports', function () {
    $user = User::factory()->create();
    $barangay = Barangay::query()->create(['name' => 'Bulanao']);

    Incident::factory()->create([
        'reference_no' => 'RQ-2026-0042',
        'barangay_id' => $barangay->id,
        'status' => 'dispatched',
    ]);

    $this->actingAs($user)
        ->get(route('incidents.create', ['current_team' => $user->currentTeam->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/create')
            ->has('barangays', 1)
            ->where('barangays.0.name', 'Bulanao')
            ->has('accidentTypes', 5)
            ->has('severities', 3)
            ->has('recent', 1)
            ->where('recent.0.referenceNo', 'RQ-2026-0042'),
        );
});

test('a filed report is stored with a generated reference number', function () {
    $user = User::factory()->create();
    $barangay = Barangay::query()->create([
        'name' => 'Bulanao',
        'latitude' => 17.4212345,
        'longitude' => 121.4456789,
    ]);

    $response = $this->actingAs($user)->post(
        route('incidents.store', ['current_team' => $user->currentTeam->slug]),
        [
            'caller_name' => 'Maria Santos',
            'caller_phone' => '09171234567',
            'source' => 'concerned_citizen',
            'incident_category' => 'road_accident',
            'concern' => 'Road accident',
            'accident_type' => 'motorcycle_collision',
            'cause_of_incident' => 'Collision of two motorcycles',
            'severity' => 'serious',
            'barangay_id' => $barangay->id,
            'scene_location' => 'National Road, Bulanao',
            'patients_count' => 2,
            'is_sos' => true,
        ],
    );

    $response->assertRedirect(route('incidents.create', ['current_team' => $user->currentTeam->slug]));

    $incident = Incident::query()->sole();

    expect($incident->reference_no)->toBe('RQ-'.now()->format('Y').'-0001')
        ->and($incident->status)->toBe('new')
        ->and($incident->reporter_id)->toBe($user->id)
        ->and($incident->is_sos)->toBeTrue()
        ->and($incident->scene_location)->toBe('National Road, Bulanao')
        ->and((float) $incident->latitude)->toBe(17.4212345)
        ->and((float) $incident->longitude)->toBe(121.4456789);
});

test('the reference number continues the sequence for the year', function () {
    $user = User::factory()->create();

    Incident::factory()->create([
        'reference_no' => 'RQ-'.now()->format('Y').'-0007',
    ]);

    $this->actingAs($user)->post(
        route('incidents.store', ['current_team' => $user->currentTeam->slug]),
        [
            'caller_name' => 'Juan Dela Cruz',
            'incident_category' => 'road_accident',
            'accident_type' => 'hit_and_run',
            'severity' => 'minor',
            'scene_location' => 'Bulo highway',
        ],
    )->assertRedirect();

    expect(Incident::query()->where('reference_no', 'like', 'RQ-%')->orderByDesc('id')->value('reference_no'))
        ->toBe('RQ-'.now()->format('Y').'-0008');
});

test('a filed report requires the caller, category, accident type, severity and location', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('incidents.store', ['current_team' => $user->currentTeam->slug]), [])
        ->assertSessionHasErrors([
            'caller_name',
            'incident_category',
            'accident_type',
            'severity',
            'scene_location',
        ]);

    expect(Incident::query()->count())->toBe(0);
});
