<?php

use App\Models\Incident;
use App\Models\User;

function duplicateBearer(User $user): string
{
    return $user->createToken('dup-test')->plainTextToken;
}

test('same citizen reporting twice returns the existing incident as a duplicate', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $first = $this->withHeader('Authorization', 'Bearer '.duplicateBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4136,
            'longitude' => 121.4444,
            'accident_type' => 'other',
            'severity' => 'minor',
        ])->assertCreated();

    $firstId = $first->json('id');

    $second = $this->withHeader('Authorization', 'Bearer '.duplicateBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4136,
            'longitude' => 121.4444,
            'accident_type' => 'other',
            'severity' => 'minor',
        ])
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('id', $firstId);

    expect(Incident::count())->toBe(1);
    expect(Incident::first()->reports_count)->toBe(2);
});

test('two citizens 50 meters apart reuse the existing incident', function () {
    $firstCitizen = User::factory()->create(['role' => 'citizen']);
    $secondCitizen = User::factory()->create(['role' => 'citizen']);

    Incident::create([
        'reference_no' => 'RQ-2026-0001',
        'reporter_id' => $firstCitizen->id,
        'caller_name' => $firstCitizen->name,
        'concern' => 'Road accident',
        'accident_type' => 'other',
        'severity' => 'minor',
        'status' => 'new',
        'latitude' => 17.4136,
        'longitude' => 121.4444,
        'reported_at' => now(),
        'reports_count' => 1,
    ]);

    $this->withHeader('Authorization', 'Bearer '.duplicateBearer($secondCitizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.41405,
            'longitude' => 121.4444,
            'accident_type' => 'other',
            'severity' => 'minor',
        ])
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('message', 'Your report was already received. We are assigning a responder.');

    expect(Incident::count())->toBe(1);
});

test('two citizens 500 meters apart create a new incident', function () {
    $firstCitizen = User::factory()->create(['role' => 'citizen']);
    $secondCitizen = User::factory()->create(['role' => 'citizen']);

    Incident::create([
        'reference_no' => 'RQ-2026-0001',
        'reporter_id' => $firstCitizen->id,
        'caller_name' => $firstCitizen->name,
        'concern' => 'Road accident',
        'accident_type' => 'other',
        'severity' => 'minor',
        'status' => 'new',
        'latitude' => 17.4136,
        'longitude' => 121.4444,
        'reported_at' => now(),
        'reports_count' => 1,
    ]);

    $this->withHeader('Authorization', 'Bearer '.duplicateBearer($secondCitizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4181,
            'longitude' => 121.4444,
            'accident_type' => 'other',
            'severity' => 'minor',
        ])
        ->assertCreated()
        ->assertJsonPath('duplicate', false);

    expect(Incident::count())->toBe(2);
});

test('a transported incident does not block a new report', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    Incident::create([
        'reference_no' => 'RQ-2026-9999',
        'reporter_id' => $citizen->id,
        'caller_name' => $citizen->name,
        'concern' => 'Road accident',
        'accident_type' => 'other',
        'severity' => 'minor',
        'status' => 'transported',
        'latitude' => 17.4136,
        'longitude' => 121.4444,
        'reported_at' => now(),
    ]);

    $this->withHeader('Authorization', 'Bearer '.duplicateBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4136,
            'longitude' => 121.4444,
            'accident_type' => 'other',
            'severity' => 'minor',
        ])
        ->assertCreated()
        ->assertJsonPath('duplicate', false);

    expect(Incident::count())->toBe(2);
});

test('duplicate messages match the incident status', function () {
    $baseLat = 17.4136;
    $baseLon = 121.4444;

    $cases = [
        'verified' => 'Your report was already received. We are assigning a responder.',
        'dispatched' => 'A responder team is already on the way to your area.',
        'en_route' => 'A responder team is already on the way to your area.',
        'on_scene' => 'Responders are already at the scene.',
    ];

    foreach ($cases as $status => $expectedMessage) {
        Incident::query()->delete();
        $reporter = User::factory()->create(['role' => 'citizen']);
        $citizen = User::factory()->create(['role' => 'citizen']);

        Incident::create([
            'reference_no' => 'RQ-2026-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'reporter_id' => $reporter->id,
            'caller_name' => $reporter->name,
            'concern' => 'Road accident',
            'accident_type' => 'other',
            'severity' => 'minor',
            'status' => $status,
            'latitude' => $baseLat,
            'longitude' => $baseLon,
            'reported_at' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.duplicateBearer($citizen))
            ->postJson('/api/incidents', [
                'latitude' => $baseLat,
                'longitude' => $baseLon,
                'accident_type' => 'other',
                'severity' => 'minor',
            ])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('message', $expectedMessage);
    }
});
