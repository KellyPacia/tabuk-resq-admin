<?php

use App\Models\User;
use App\Models\UserChangeAudit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('register:127.0.0.1');
});

function runAdminApprovalBackfill(): void
{
    $migration = require database_path('migrations/2026_12_06_000004_backfill_approved_at_for_existing_admins.php');

    $migration->up();
}

test('the backfill approves pre-existing admins and leaves new registrations alone', function () {
    $existing = User::factory()->create(['role' => 'admin']);
    $existing->forceFill([
        'approved_at' => null,
        'admin_status' => User::ADMIN_STATUS_PENDING,
        'requested_at' => null,
        'created_at' => now()->subDays(30),
    ])->save();

    $registered = User::factory()->create(['role' => 'admin']);
    $registered->forceFill([
        'approved_at' => null,
        'admin_status' => User::ADMIN_STATUS_PENDING,
        'requested_at' => now()->subHour(),
        'created_at' => now()->subDay(),
    ])->save();

    $createdLater = User::factory()->create(['role' => 'admin']);
    $createdLater->forceFill([
        'approved_at' => null,
        'admin_status' => User::ADMIN_STATUS_PENDING,
        'requested_at' => null,
        'created_at' => now()->addMinute(),
    ])->save();

    runAdminApprovalBackfill();

    expect($existing->fresh()->approved_at)->not->toBeNull()
        ->and($existing->fresh()->admin_status)->toBe(User::ADMIN_STATUS_APPROVED)
        ->and($registered->fresh()->approved_at)->toBeNull()
        ->and($registered->fresh()->admin_status)->toBe(User::ADMIN_STATUS_PENDING)
        ->and($createdLater->fresh()->approved_at)->toBeNull();
});

test('the backfill is idempotent', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $admin->forceFill([
        'approved_at' => null,
        'admin_status' => User::ADMIN_STATUS_PENDING,
        'requested_at' => null,
        'created_at' => now()->subDay(),
    ])->save();

    runAdminApprovalBackfill();
    $firstApprovedAt = $admin->fresh()->approved_at;

    runAdminApprovalBackfill();

    expect($admin->fresh()->approved_at->equalTo($firstApprovedAt))->toBeTrue();
});

test('a backfilled admin can log in again', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $admin->forceFill([
        'approved_at' => null,
        'admin_status' => User::ADMIN_STATUS_PENDING,
        'requested_at' => null,
        'created_at' => now()->subDay(),
    ])->save();

    expect($admin->fresh()->isAdminApproved())->toBeFalse();

    runAdminApprovalBackfill();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($admin->fresh());
});

test('admin:approve approves an administrator and records a console audit entry', function () {
    $admin = User::factory()->adminPending()->create();

    $this->artisan('admin:approve', ['email' => $admin->email])
        ->assertSuccessful();

    $admin->refresh();

    expect($admin->approved_at)->not->toBeNull()
        ->and($admin->admin_status)->toBe(User::ADMIN_STATUS_APPROVED)
        ->and($admin->isAdminApproved())->toBeTrue();

    expect(UserChangeAudit::where('action', 'admin_approved')
        ->where('target_id', $admin->id)
        ->where('source', 'console')
        ->whereNull('actor_id')
        ->exists())->toBeTrue();
});

test('admin:approve refuses unknown accounts and non administrators', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->artisan('admin:approve', ['email' => 'missing@example.com'])
        ->assertFailed();

    $this->artisan('admin:approve', ['email' => $citizen->email])
        ->assertFailed();

    expect($citizen->fresh()->approved_at)->not->toBeNull()
        ->and(UserChangeAudit::where('source', 'console')->count())->toBe(0);
});

test('admin:approve is safe to run twice', function () {
    $admin = User::factory()->adminPending()->create();

    $this->artisan('admin:approve', ['email' => $admin->email])->assertSuccessful();
    $approvedAt = $admin->fresh()->approved_at;

    $this->artisan('admin:approve', ['email' => $admin->email])->assertSuccessful();

    expect($admin->fresh()->approved_at->equalTo($approvedAt))->toBeTrue()
        ->and(UserChangeAudit::where('action', 'admin_approved')->count())->toBe(1);
});

test('admin:list shows every administrator with its approval status', function () {
    $approved = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->adminPending()->create();
    $rejected = User::factory()->adminRejected()->create();

    $exitCode = Artisan::call('admin:list');
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain($approved->email)
        ->and($output)->toContain($pending->email)
        ->and($output)->toContain($rejected->email)
        ->and($output)->toContain(User::ADMIN_STATUS_APPROVED)
        ->and($output)->toContain(User::ADMIN_STATUS_PENDING)
        ->and($output)->toContain(User::ADMIN_STATUS_REJECTED);
});

test('a fresh install still auto approves the first registrant and lists them as approved', function () {
    expect(User::query()->where('role', 'admin')->exists())->toBeFalse();

    $this->post('/register', [
        'name' => 'First Admin',
        'email' => 'first-admin@example.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
        'data_privacy_consent' => '1',
    ]);

    $admin = User::where('email', 'first-admin@example.com')->firstOrFail();

    expect($admin->approved_at)->not->toBeNull()
        ->and($admin->isAdminApproved())->toBeTrue();

    $exitCode = Artisan::call('admin:list');
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain($admin->email)
        ->and($output)->toContain(User::ADMIN_STATUS_APPROVED);
});
