<?php

use App\Models\Hospital;
use App\Models\Incident;

test('the prune command dry run lists outside hospitals without deleting them', function () {
    Hospital::factory()->create([
        'name' => 'Inside Hospital',
        'latitude' => 17.4101,
        'longitude' => 121.4399,
    ]);

    Hospital::factory()->create([
        'name' => 'Outside Hospital',
        'latitude' => 17.5600,
        'longitude' => 121.3400,
    ]);

    $this->artisan('hospitals:prune-outside-tabuk', ['--dry-run' => true])
        ->assertSuccessful();

    expect(Hospital::query()->count())->toBe(2);
});

test('the prune command deletes unreferenced outside hospitals', function () {
    Hospital::factory()->create([
        'name' => 'Inside Hospital',
        'latitude' => 17.4101,
        'longitude' => 121.4399,
    ]);

    $outside = Hospital::factory()->create([
        'name' => 'Outside Hospital',
        'latitude' => 17.5600,
        'longitude' => 121.3400,
    ]);

    $referenced = Hospital::factory()->create([
        'name' => 'Referenced Outside Hospital',
        'latitude' => 17.5600,
        'longitude' => 121.3400,
    ]);
    Incident::factory()->create(['hospital_id' => $referenced->id]);

    $this->artisan('hospitals:prune-outside-tabuk')->assertSuccessful();

    expect(Hospital::query()->find($outside->id))->toBeNull()
        ->and(Hospital::query()->find($referenced->id))->not->toBeNull()
        ->and(Hospital::query()->count())->toBe(2);
});
