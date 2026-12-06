<?php

use App\Jobs\RepeatIncidentAlert;
use App\Models\Barangay;
use App\Models\DeviceToken;
use App\Models\Incident;
use App\Models\User;
use App\Support\Push\PushMessenger;
use Illuminate\Support\Facades\Queue;

function alarmToken(User $user): string
{
    return $user->createToken('alarm-test')->plainTextToken;
}

function alarmDevice(User $user, string $token): DeviceToken
{
    return DeviceToken::query()->create([
        'user_id' => $user->id,
        'token' => $token,
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);
}

test('a new incident sends a data-only alarm with high priority and the alarm channel', function () {
    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    alarmDevice($responder, 'alarm-token');

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly): bool => $tokens === ['alarm-token']
                && $data['type'] === 'new_incident'
                && $data['severity'] === 'serious'
                && $data['repeat'] === '0'
                && isset($data['incident_id'], $data['latitude'], $data['longitude'], $data['expires_at'])
                && $channel === 'incident_alarm'
                && $priority === 'high'
                && $dataOnly === true)
            ->andReturn([]);
    });

    $this->withHeader('Authorization', 'Bearer '.alarmToken($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4100,
            'longitude' => 121.4400,
            'accident_type' => 'motorcycle_collision',
            'severity' => 'serious',
        ])
        ->assertCreated();
});

test('an unanswered alarm is repeated by a delayed job and stops once accepted', function () {
    config(['queue.default' => 'database', 'push.sync' => false]);
    Queue::fake();

    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    alarmDevice($responder, 'alarm-token');

    $this->withHeader('Authorization', 'Bearer '.alarmToken($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4100,
            'longitude' => 121.4400,
            'accident_type' => 'vehicle_collision',
            'severity' => 'minor',
        ])
        ->assertCreated();

    Queue::assertPushed(RepeatIncidentAlert::class, fn (RepeatIncidentAlert $job): bool => $job->repeat === 1
        && $job->delay instanceof DateTimeInterface);
});

test('the repeat job re-sends the alarm with a repeat counter', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    alarmDevice($responder, 'alarm-token');

    $incident = Incident::factory()->create([
        'status' => 'new',
        'assigned_user_id' => null,
        'reported_at' => now()->subMinute(),
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly): bool => $data['repeat'] === '3'
                && $data['type'] === 'new_incident'
                && $channel === 'incident_alarm'
                && $dataOnly === true)
            ->andReturn([]);
    });

    (new RepeatIncidentAlert($incident->id, 3))->handle(app(PushMessenger::class));
});

test('the repeat job stays quiet once the incident is taken or closed', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    alarmDevice($responder, 'alarm-token');

    $accepted = Incident::factory()->create([
        'status' => 'dispatched',
        'assigned_user_id' => $responder->id,
    ]);

    $cancelled = Incident::factory()->create([
        'status' => 'cancelled',
        'assigned_user_id' => null,
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldNotReceive('send');
    });

    (new RepeatIncidentAlert($accepted->id, 2))->handle(app(PushMessenger::class));
    (new RepeatIncidentAlert($cancelled->id, 2))->handle(app(PushMessenger::class));
});

test('accepting an incident stops the alarm on the other responders phones', function () {
    $first = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);
    $second = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved', 'on_duty' => true, 'duty_status' => 'available']);

    alarmDevice($first, 'first-token');
    alarmDevice($second, 'second-token');

    $incident = Incident::factory()->create([
        'status' => 'new',
        'assigned_user_id' => null,
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly): bool => $tokens === ['second-token']
                && $data['type'] === 'incident_taken'
                && $data['incident_id'] !== ''
                && $channel === 'incident_alarm'
                && $dataOnly === true)
            ->andReturn([]);
    });

    $this->withHeader('Authorization', 'Bearer '.alarmToken($first))
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertOk();
});

test('the dashboard feed reports incidents still waiting for a responder', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $waiting = Incident::factory()->create([
        'status' => 'new',
        'assigned_user_id' => null,
        'reported_at' => now()->subSeconds(100),
    ]);

    Incident::factory()->create([
        'status' => 'dispatched',
        'assigned_user_id' => User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved'])->id,
        'reported_at' => now()->subSeconds(120),
    ]);

    $this->actingAs($admin)
        ->getJson(route('dashboard.live-incidents', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk()
        ->assertJsonCount(1, 'awaiting')
        ->assertJsonPath('awaiting.0.id', $waiting->id)
        ->assertJsonPath('awaiting.0.no_responder', true)
        ->assertJsonPath('no_responder_after_seconds', 90);
});

test('an incident waiting less than ninety seconds is not flagged yet', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    Incident::factory()->create([
        'status' => 'new',
        'assigned_user_id' => null,
        'reported_at' => now()->subSeconds(20),
    ]);

    $this->actingAs($admin)
        ->getJson(route('dashboard.live-incidents', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk()
        ->assertJsonPath('awaiting.0.no_responder', false)
        ->assertJsonPath('awaiting.0.seconds_waiting', 20);
});
