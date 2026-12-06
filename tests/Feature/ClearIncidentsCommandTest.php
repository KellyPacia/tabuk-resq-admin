<?php

use App\Models\Advisory;
use App\Models\Incident;
use App\Models\PcrReport;
use App\Models\ResponderLocation;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

function seedIncidentsForClear(): array
{
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Keeper']);
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
        'duty_started_at' => now(),
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'photo_path' => 'incident-photos/scene.jpg',
        'voice_audio_path' => 'incident-voice/report.wav',
    ]);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'date_of_incident' => now()->toDateString(),
    ]);

    ResponderLocation::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'latitude' => 17.42,
        'longitude' => 121.45,
        'recorded_at' => now(),
    ]);

    $advisory = Advisory::create([
        'title' => 'Keep me',
        'message' => 'This advisory must survive.',
        'created_by' => $admin->id,
        'published_at' => now(),
    ]);

    Storage::disk('local')->put('incident-photos/scene.jpg', 'photo');
    Storage::disk('local')->put('incident-voice/report.wav', 'voice');

    return compact('admin', 'citizen', 'responder', 'incident', 'report', 'advisory');
}

test('clear incidents deletes incidents and keeps users', function () {
    Storage::fake('local');

    ['admin' => $admin, 'citizen' => $citizen, 'responder' => $responder, 'advisory' => $advisory] = seedIncidentsForClear();

    $this->artisan('app:clear-incidents')
        ->expectsQuestion('Type RESET to delete this data', 'RESET')
        ->assertSuccessful();

    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($citizen->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($responder->id)->exists())->toBeTrue()
        ->and(Incident::query()->count())->toBe(0)
        ->and(PcrReport::query()->count())->toBe(0)
        ->and(ResponderLocation::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('incident-photos'))->toBe([])
        ->and(Storage::disk('local')->allFiles('incident-voice'))->toBe([])
        ->and($responder->fresh()->on_duty)->toBeFalse()
        ->and($responder->fresh()->duty_started_at)->toBeNull();

    $this->assertDatabaseHas('advisories', ['id' => $advisory->id]);
});

test('clear incidents dry run deletes nothing', function () {
    Storage::fake('local');

    ['incident' => $incident] = seedIncidentsForClear();

    $this->artisan('app:clear-incidents', ['--dry-run' => true])
        ->assertSuccessful();

    expect(Incident::query()->whereKey($incident->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists('incident-photos/scene.jpg'))->toBeTrue();
});

test('clear incidents force skips reset prompt', function () {
    Storage::fake('local');

    seedIncidentsForClear();

    $this->artisan('app:clear-incidents', ['--force' => true])
        ->assertSuccessful();

    expect(Incident::query()->count())->toBe(0);
});

test('clear incidents aborts without RESET', function () {
    Storage::fake('local');

    ['citizen' => $citizen] = seedIncidentsForClear();

    $this->artisan('app:clear-incidents')
        ->expectsQuestion('Type RESET to delete this data', 'no')
        ->assertFailed();

    expect(Incident::query()->count())->toBe(1);
});

test('clear incidents refuses production without force', function () {
    Storage::fake('local');

    seedIncidentsForClear();

    $this->app['env'] = 'production';

    $this->artisan('app:clear-incidents')
        ->assertFailed();

    expect(Incident::query()->count())->toBe(1);
});
