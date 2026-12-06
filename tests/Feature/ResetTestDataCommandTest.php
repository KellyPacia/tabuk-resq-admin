<?php

use App\Models\Advisory;
use App\Models\DeviceToken;
use App\Models\Incident;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\ResponderLocation;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

function seedTestDataForReset(): array
{
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Keeper']);
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
    ]);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'date_of_incident' => now()->toDateString(),
    ]);

    PcrPatient::create([
        'pcr_report_id' => $report->id,
        'name' => 'Test Patient',
    ]);

    ResponderLocation::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'latitude' => 17.42,
        'longitude' => 121.45,
        'recorded_at' => now(),
    ]);

    DeviceToken::create([
        'user_id' => $responder->id,
        'token' => 'reset-token',
        'platform' => 'android',
    ]);

    $advisory = Advisory::create([
        'title' => 'Keep me',
        'message' => 'This advisory must survive the reset.',
        'created_by' => $citizen->id,
        'published_at' => now(),
    ]);

    Storage::disk('local')->put('incident-photos/scene.jpg', 'photo');
    Storage::disk('local')->put('incident-voice/report.wav', 'voice');

    return compact('admin', 'citizen', 'responder', 'incident', 'report', 'advisory');
}

test('the reset command previews and deletes test data after RESET', function () {
    Storage::fake('local');

    ['admin' => $admin, 'citizen' => $citizen, 'responder' => $responder, 'advisory' => $advisory] = seedTestDataForReset();

    $this->artisan('app:reset-test-data')
        ->expectsQuestion('Type RESET to delete this data', 'RESET')
        ->assertSuccessful();

    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($citizen->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($responder->id)->exists())->toBeFalse()
        ->and(Incident::query()->count())->toBe(0)
        ->and(PcrReport::query()->count())->toBe(0)
        ->and(PcrPatient::query()->count())->toBe(0)
        ->and(ResponderLocation::query()->count())->toBe(0)
        ->and(DeviceToken::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('incident-photos'))->toBe([])
        ->and(Storage::disk('local')->allFiles('incident-voice'))->toBe([]);

    $this->assertDatabaseHas('advisories', [
        'id' => $advisory->id,
        'created_by' => $admin->id,
    ]);
});

test('the dry run option deletes nothing', function () {
    Storage::fake('local');

    ['citizen' => $citizen, 'incident' => $incident] = seedTestDataForReset();

    $this->artisan('app:reset-test-data', ['--dry-run' => true])
        ->assertSuccessful();

    expect(User::query()->whereKey($citizen->id)->exists())->toBeTrue()
        ->and(Incident::query()->whereKey($incident->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists('incident-photos/scene.jpg'))->toBeTrue();
});

test('anything other than RESET aborts the reset', function () {
    Storage::fake('local');

    ['citizen' => $citizen] = seedTestDataForReset();

    $this->artisan('app:reset-test-data')
        ->expectsQuestion('Type RESET to delete this data', 'yes')
        ->assertFailed();

    expect(User::query()->whereKey($citizen->id)->exists())->toBeTrue();
});

test('the reset refuses to run in production without force', function () {
    Storage::fake('local');

    ['citizen' => $citizen] = seedTestDataForReset();

    $this->app['env'] = 'production';

    $this->artisan('app:reset-test-data')
        ->assertFailed();

    expect(User::query()->whereKey($citizen->id)->exists())->toBeTrue();
});

test('the reset clears ids so real data starts again at one', function () {
    Storage::fake('local');

    seedTestDataForReset();

    $this->artisan('app:reset-test-data')
        ->expectsQuestion('Type RESET to delete this data', 'RESET')
        ->assertSuccessful();

    expect(Incident::factory()->create()->id)->toBe(1);
});
