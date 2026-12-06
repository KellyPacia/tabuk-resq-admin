<?php

use App\Models\Hospital;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * @return array<int, array<string, mixed>>
 */
function overpassElements(): array
{
    return [
        [
            'type' => 'node',
            'id' => 101,
            'lat' => 17.4101,
            'lon' => 121.4399,
            'tags' => [
                'amenity' => 'hospital',
                'name' => 'Kalinga Provincial Hospital',
                'phone' => '09996138625',
                'addr:street' => 'Kalinga-Cagayan Road',
                'addr:city' => 'Tabuk',
            ],
        ],
        [
            'type' => 'way',
            'id' => 202,
            'center' => ['lat' => 17.4200, 'lon' => 121.4500],
            'tags' => ['amenity' => 'hospital', 'name' => 'Almora General Hospital'],
        ],
        [
            'type' => 'node',
            'id' => 303,
            'lat' => 17.4300,
            'lon' => 121.4600,
            'tags' => ['amenity' => 'clinic', 'emergency' => 'yes', 'name' => 'Tabuk Emergency Clinic'],
        ],
        [
            'type' => 'node',
            'id' => 404,
            'lat' => 17.4400,
            'lon' => 121.4700,
            'tags' => ['amenity' => 'clinic', 'name' => 'Dental Clinic'],
        ],
        [
            'type' => 'node',
            'id' => 505,
            'lat' => 17.4500,
            'lon' => 121.4800,
            'tags' => ['amenity' => 'hospital'],
        ],
    ];
}

test('the import saves named OSM hospitals and emergency clinics once', function () {
    Http::fake(['*' => Http::response(['elements' => overpassElements()], 200)]);

    $this->artisan('hospitals:import')->assertSuccessful();

    expect(Hospital::query()->count())->toBe(3);

    $this->assertDatabaseHas('hospitals', [
        'name' => 'Kalinga Provincial Hospital',
        'address' => 'Kalinga-Cagayan Road, Tabuk',
        'phone' => '09996138625',
        'source' => 'osm',
        'osm_id' => 'node/101',
        'is_active' => true,
        'is_verified' => false,
    ]);

    $this->assertDatabaseHas('hospitals', [
        'name' => 'Almora General Hospital',
        'osm_id' => 'way/202',
        'source' => 'osm',
    ]);

    $this->assertDatabaseHas('hospitals', [
        'name' => 'Tabuk Emergency Clinic',
        'source' => 'osm',
    ]);

    // A clinic that does not declare emergency care, and an unnamed hospital,
    // are not destinations we can send an ambulance to.
    $this->assertDatabaseMissing('hospitals', ['name' => 'Dental Clinic']);

    // Running the same import again skips every row it already has.
    $this->artisan('hospitals:import')->assertSuccessful();

    expect(Hospital::query()->count())->toBe(3);
});

test('a dry run lists the hospitals without saving them', function () {
    Http::fake(['*' => Http::response(['elements' => overpassElements()], 200)]);

    $this->artisan('hospitals:import', ['--dry-run' => true])->assertSuccessful();

    expect(Hospital::query()->count())->toBe(0);
});

test('the import fails cleanly when Overpass cannot be reached', function () {
    Http::fake(['*' => Http::response('busy', 502)]);

    $this->artisan('hospitals:import')->assertFailed();

    expect(Hospital::query()->count())->toBe(0);
});

test('a mirror that times out is skipped instead of crashing the import', function () {
    $calls = 0;

    Http::fake(function () use (&$calls) {
        $calls++;

        if ($calls === 1) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response(['elements' => overpassElements()], 200);
    });

    $this->artisan('hospitals:import')->assertSuccessful();

    expect(Hospital::query()->count())->toBe(3);
});
