<?php

use App\Jobs\SendPushNotification;
use App\Models\Barangay;
use App\Models\DeviceToken;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\User;
use App\Support\Push\FirebaseAccessToken;
use App\Support\Push\PushDispatcher;
use App\Support\Push\PushMessenger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function pushBearer(User $user): string
{
    return $user->createToken('push-test')->plainTextToken;
}

function registerDevice(User $user, string $token): DeviceToken
{
    return DeviceToken::query()->create([
        'user_id' => $user->id,
        'token' => $token,
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);
}

test('a user can register, refresh and remove a device token', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->postJson('/api/device-token', ['token' => 'fcm-token-1', 'platform' => 'android'])
        ->assertCreated()
        ->assertJsonPath('platform', 'android');

    expect(DeviceToken::query()->where('token', 'fcm-token-1')->value('user_id'))->toBe($citizen->id);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->postJson('/api/device-token', ['token' => 'fcm-token-1'])
        ->assertOk();

    expect(DeviceToken::query()->count())->toBe(1)
        ->and(DeviceToken::query()->firstOrFail()->last_seen_at)->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->deleteJson('/api/device-token', ['token' => 'fcm-token-1'])
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(DeviceToken::query()->count())->toBe(0);
});

test('a device token is required and only an authenticated user can register one', function () {
    $this->postJson('/api/device-token', ['token' => 'fcm-token-1'])->assertUnauthorized();

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->postJson('/api/device-token', ['platform' => 'android'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['token']);
});

test('a new incident alerts every approved responder on duty', function () {
    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $onDuty = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);
    $offDuty = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false,
    ]);
    $pending = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'responder_status' => 'pending',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    registerDevice($onDuty, 'on-duty-token');
    registerDevice($offDuty, 'off-duty-token');
    registerDevice($pending, 'pending-token');

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly): bool => $tokens === ['on-duty-token']
                && $body === 'Motorcycle collision · Serious · Bulanao'
                && $data['type'] === 'new_incident'
                && $data['severity'] === 'serious'
                && isset($data['latitude'], $data['longitude'], $data['expires_at'])
                && $channel === 'incident_alarm'
                && $priority === 'high'
                && $dataOnly === true)
            ->andReturn([]);
    });

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4100,
            'longitude' => 121.4400,
            'accident_type' => 'motorcycle_collision',
            'severity' => 'serious',
        ])
        ->assertCreated();
});

test('accepting an incident notifies the reporter', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'name' => 'Crew Leader',
    ]);

    registerDevice($citizen, 'citizen-token');

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => null,
        'status' => 'new',
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel): bool => $tokens === ['citizen-token']
                && $title === 'Responder accepted'
                && str_contains($body, 'Crew Leader')
                && $data['status'] === 'accepted'
                && $channel === 'incident_alerts')
            ->andReturn([]);
    });

    $this->withHeader('Authorization', 'Bearer '.pushBearer($responder))
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertOk();
});

test('each field status notifies the reporter', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    registerDevice($citizen, 'citizen-token');

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4101,
        'longitude' => 121.4399,
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $pushed = [];

    $this->mock(PushMessenger::class, function ($mock) use (&$pushed): void {
        $mock->shouldReceive('send')
            ->times(4)
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data) use (&$pushed): array {
                $pushed[] = [$title, $data['status']];

                return [];
            });
    });

    $steps = [
        'en_route' => [],
        'on_scene' => [],
        'transported' => ['hospital_id' => $hospital->id],
        'resolved' => [],
    ];

    foreach ($steps as $status => $extra) {
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.pushBearer($responder))
            ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => $status] + $extra)
            ->assertOk();
    }

    expect($pushed)->toBe([
        ['Help is on the way', 'en_route'],
        ['Responder on scene', 'on_scene'],
        ['On the way to hospital', 'transported'],
        ['Incident resolved', 'resolved'],
    ]);
});

test('tokens Firebase rejects as unregistered are deleted', function () {
    Http::fake([
        'https://fcm.googleapis.com/*' => Http::response([
            'error' => [
                'status' => 'NOT_FOUND',
                'details' => [[
                    '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                    'errorCode' => 'UNREGISTERED',
                ]],
            ],
        ], 404),
    ]);

    $this->mock(FirebaseAccessToken::class, function ($mock): void {
        $mock->shouldReceive('token')->andReturn('access-token');
        $mock->shouldReceive('projectId')->andReturn('tabuk-resq');
    });

    registerDevice(User::factory()->create(), 'stale-token');

    (new SendPushNotification(
        ['stale-token'],
        'New road accident',
        'Test',
        ['incident_id' => '42', 'severity' => 'serious'],
        'incident_alerts',
    ))
        ->handle(app(PushMessenger::class));

    expect(DeviceToken::query()->count())->toBe(0);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/tabuk-resq/messages:send'
        && $request['message']['token'] === 'stale-token'
        && $request['message']['android']['priority'] === 'high'
        && $request['message']['android']['notification']['channel_id'] === 'incident_alerts'
        && $request['message']['data']['incident_id'] === '42');
});

test('pushes are queued when a queue worker connection is configured', function () {
    config(['queue.default' => 'database', 'push.sync' => false]);
    Queue::fake();

    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    registerDevice($responder, 'on-duty-token');

    $this->withHeader('Authorization', 'Bearer '.pushBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => 17.4100,
            'longitude' => 121.4400,
            'accident_type' => 'vehicle_collision',
            'severity' => 'minor',
        ])
        ->assertCreated();

    Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job): bool => $job->tokens === ['on-duty-token']
        && $job->title === 'New road accident'
        && $job->channel === 'incident_alarm'
        && $job->dataOnly === true);
});

test('pushes are sent inline when no queue worker is running', function () {
    config(['queue.default' => 'database', 'push.sync' => true]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')->once()->andReturn([]);
    });

    PushDispatcher::send(['on-duty-token'], 'New road accident', 'Test');
});

test('an admin duty toggle pushes duty_changed to that responder only', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);
    $other = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);

    registerDevice($target, 'target-token');
    registerDevice($other, 'other-token');

    $pushed = [];

    $this->mock(PushMessenger::class, function ($mock) use (&$pushed): void {
        $mock->shouldReceive('send')
            ->twice()
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly) use (&$pushed): array {
                $pushed[] = [$tokens, $body, $data, $priority, $dataOnly];

                return [];
            });
    });

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $target->id,
        ]))
        ->assertRedirect();

    expect($target->fresh()->on_duty)->toBeTrue()
        ->and($target->fresh()->duty_status)->toBe('available');

    $this->actingAs($admin)
        ->patch(route('duty.toggle', [
            'current_team' => $admin->currentTeam->slug,
            'staff' => $target->id,
        ]))
        ->assertRedirect();

    expect($pushed)->toBe([
        [
            ['target-token'],
            'You are now ON DUTY (set by CDRRMO)',
            ['type' => 'duty_changed', 'duty_status' => 'available'],
            'high',
            false,
        ],
        [
            ['target-token'],
            'You are now OFF DUTY (set by CDRRMO)',
            ['type' => 'duty_changed', 'duty_status' => 'off_duty'],
            'high',
            false,
        ],
    ]);
});

test('a responder changing their own duty from the app sends no push', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => false, 'duty_status' => 'off_duty',
    ]);

    registerDevice($responder, 'self-token');

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldNotReceive('send');
    });

    $this->withHeader('Authorization', 'Bearer '.pushBearer($responder))
        ->patchJson('/api/responder/duty', ['duty_status' => 'available'])
        ->assertOk()
        ->assertJsonPath('duty_status', 'available');
});

test('resolving an incident pushes the automatic duty change to the responder', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'on_mission',
    ]);

    registerDevice($responder, 'mission-token');

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority, bool $dataOnly): bool => $tokens === ['mission-token']
                && $body === 'You are now ON DUTY (set by CDRRMO)'
                && $data === ['type' => 'duty_changed', 'duty_status' => 'available']
                && $priority === 'high'
                && $dataOnly === false)
            ->andReturn([]);
    });

    $this->withHeader('Authorization', 'Bearer '.pushBearer($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk();
});
