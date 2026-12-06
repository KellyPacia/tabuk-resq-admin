<?php

use App\Models\Advisory;
use App\Models\Barangay;
use App\Models\DeviceToken;
use App\Models\Incident;
use App\Models\User;
use App\Support\Push\AdvisoryNotifier;
use App\Support\Push\PushMessenger;

function dutyApiToken(User $user): string
{
    return $user->createToken('duty-consistency-test')->plainTextToken;
}

test('setting duty_status to available sets on_duty true', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);

    $this->withHeader('Authorization', 'Bearer '.dutyApiToken($responder))
        ->patchJson('/api/responder/duty', ['duty_status' => 'available'])
        ->assertOk()
        ->assertJsonPath('duty_status', 'available')
        ->assertJsonPath('on_duty', true);

    expect($responder->fresh()->on_duty)->toBeTrue()
        ->and($responder->fresh()->duty_status)->toBe('available');
});

test('setting duty_status to off_duty sets on_duty false', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $this->withHeader('Authorization', 'Bearer '.dutyApiToken($responder))
        ->patchJson('/api/responder/duty', ['duty_status' => 'off_duty'])
        ->assertOk()
        ->assertJsonPath('duty_status', 'off_duty')
        ->assertJsonPath('on_duty', false);

    expect($responder->fresh()->on_duty)->toBeFalse()
        ->and($responder->fresh()->duty_status)->toBe('off_duty');
});

test('an off-duty responder gets an empty alerts list', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);

    Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.dutyApiToken($responder))
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonCount(0, 'alerts')
        ->assertJsonPath('duty_status', 'off_duty')
        ->assertJsonPath('on_duty', false);
});

test('an on-duty responder alert response includes their duty status', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    $this->withHeader('Authorization', 'Bearer '.dutyApiToken($responder))
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonCount(0, 'alerts')
        ->assertJsonPath('duty_status', 'available')
        ->assertJsonPath('on_duty', true);
});

test('an off-duty responder receives no new-incident push', function () {
    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $offDuty = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);

    DeviceToken::query()->create([
        'user_id' => $offDuty->id,
        'token' => 'off-duty-token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldNotReceive('send');
    });

    $this->withHeader('Authorization', 'Bearer '.dutyApiToken($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4100,
            'longitude' => 121.4400,
            'accident_type' => 'motorcycle_collision',
            'severity' => 'serious',
        ])
        ->assertCreated();
});

test('an off-duty responder still receives advisory push notifications', function () {
    $offDuty = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);

    DeviceToken::query()->create([
        'user_id' => $offDuty->id,
        'token' => 'off-duty-advisory-token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    $advisory = Advisory::query()->create([
        'title' => 'Test advisory',
        'message' => 'Stay safe.',
        'severity' => 'normal',
        'published_at' => now(),
        'is_active' => true,
        'created_by' => User::factory()->create()->id,
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly = false): bool => in_array('off-duty-advisory-token', $tokens, true));
    });

    AdvisoryNotifier::published($advisory);
});
