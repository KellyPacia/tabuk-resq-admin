<?php

use App\Models\Advisory;
use App\Models\DeviceToken;
use App\Models\User;
use App\Support\Push\PushMessenger;
use Inertia\Testing\AssertableInertia as Assert;

function registerAdvisoryDevice(User $user, string $token): DeviceToken
{
    return DeviceToken::query()->create([
        'user_id' => $user->id,
        'token' => $token,
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);
}

test('guests are redirected to the login page', function () {
    $this->get(route('advisories.index', ['current_team' => 'demo-team']))
        ->assertRedirect(route('login'));
});

test('non administrators cannot publish advisories', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $this->actingAs($responder)
        ->post(route('advisories.store', ['current_team' => $responder->currentTeam->slug]), [
            'title' => 'Road closure',
            'message' => 'The road is closed.',
            'severity' => 'warning',
        ])
        ->assertForbidden();

    expect(Advisory::query()->count())->toBe(0);
});

test('the active and archived pages list the right advisories', function () {
    $admin = User::factory()->create();

    Advisory::factory()->create(['title' => 'Active advisory', 'created_by' => $admin->id]);
    Advisory::factory()->expired()->create(['title' => 'Expired advisory', 'created_by' => $admin->id]);
    Advisory::factory()->archived()->create(['title' => 'Archived advisory', 'created_by' => $admin->id]);

    $this->actingAs($admin)
        ->get(route('advisories.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('advisories/index')
            ->has('advisories', 1)
            ->where('advisories.0.title', 'Active advisory')
            ->where('stats.active', 1)
            ->where('stats.archived', 2),
        );

    $this->actingAs($admin)
        ->get(route('advisories.archived', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('advisories/archived')
            ->has('advisories', 2),
        );
});

test('an administrator can publish an advisory and it is pushed to every device', function () {
    $admin = User::factory()->create();
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    registerAdvisoryDevice($citizen, 'citizen-token');
    registerAdvisoryDevice($responder, 'responder-token');

    $sent = [];

    $this->mock(PushMessenger::class, function ($mock) use (&$sent): void {
        $mock->shouldReceive('send')
            ->once()
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority) use (&$sent): array {
                $sent = compact('tokens', 'title', 'body', 'data', 'channel', 'priority');

                return [];
            });
    });

    $this->actingAs($admin)
        ->post(route('advisories.store', ['current_team' => $admin->currentTeam->slug]), [
            'title' => 'Road closure in Bulanao',
            'message' => 'The Bulanao road is closed for repairs. Use the diversion road.',
            'severity' => 'critical',
            'expires_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ])
        ->assertRedirect();

    $advisory = Advisory::query()->firstOrFail();

    expect($advisory->title)->toBe('Road closure in Bulanao')
        ->and($advisory->severity)->toBe('critical')
        ->and($advisory->created_by)->toBe($admin->id)
        ->and($advisory->published_at)->not->toBeNull()
        ->and($advisory->is_active)->toBeTrue();

    sort($sent['tokens']);

    expect($sent['tokens'])->toBe(['citizen-token', 'responder-token'])
        ->and($sent['title'])->toBe('Road closure in Bulanao')
        ->and($sent['channel'])->toBe('advisories')
        ->and($sent['priority'])->toBe('high')
        ->and($sent['data']['advisory_id'])->toBe((string) $advisory->id)
        ->and($sent['data']['severity'])->toBe('critical');
});

test('non-critical advisories are pushed at normal priority', function () {
    $admin = User::factory()->create();

    registerAdvisoryDevice(User::factory()->create(['role' => 'citizen']), 'citizen-token');

    $this->mock(PushMessenger::class, function ($mock): void {
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(fn (array $tokens, string $title, string $body, array $data, ?string $channel, ?string $priority): bool => $priority === 'normal'
                && $channel === 'advisories')
            ->andReturn([]);
    });

    $this->actingAs($admin)
        ->post(route('advisories.store', ['current_team' => $admin->currentTeam->slug]), [
            'title' => 'Water interruption',
            'message' => 'Water service is interrupted until 5 PM.',
            'severity' => 'info',
        ])
        ->assertRedirect();
});

test('expired advisories are archived by the scheduled command', function () {
    $admin = User::factory()->create();

    $expired = Advisory::factory()->expired()->create(['created_by' => $admin->id]);
    $active = Advisory::factory()->create(['created_by' => $admin->id]);

    $this->artisan('advisories:archive')->assertSuccessful();

    expect($expired->refresh()->is_active)->toBeFalse()
        ->and($active->refresh()->is_active)->toBeTrue();
});
