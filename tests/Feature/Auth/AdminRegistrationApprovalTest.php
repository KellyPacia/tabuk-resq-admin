<?php

use App\Mail\AdminAccountApprovedMail;
use App\Mail\AdminAccountRejectedMail;
use App\Models\User;
use App\Models\UserChangeAudit;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Mail::fake();
    RateLimiter::clear('register:127.0.0.1');
});

function registrationPayload(array $overrides = []): array
{
    return [
        'name' => 'Maria Santos',
        'email' => 'maria.santos@example.com',
        'phone' => '09171234567',
        'password' => 'password',
        'password_confirmation' => 'password',
        'data_privacy_consent' => '1',
        ...$overrides,
    ];
}

test('web registration creates a pending administrator', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->post('/register', registrationPayload())->assertRedirect(route('login'));

    $registrant = User::where('email', 'maria.santos@example.com')->firstOrFail();

    expect($registrant->role)->toBe('admin')
        ->and($registrant->admin_status)->toBe(User::ADMIN_STATUS_PENDING)
        ->and($registrant->is_active)->toBeTrue()
        ->and($registrant->approved_at)->toBeNull()
        ->and($registrant->requested_at)->not->toBeNull();

    $this->assertGuest();

    expect($admin->notifications()->get()->contains(
        fn ($notification): bool => ($notification->data['type'] ?? null) === 'admin_registration_requested'
    ))->toBeTrue();
});

test('a pending administrator cannot log in', function () {
    User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->adminPending()->create();

    $response = $this->post(route('login.store'), [
        'email' => $pending->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'Your admin account is waiting for approval by an existing administrator.',
    ]);

    $this->assertGuest();
});

test('a rejected administrator cannot log in', function () {
    User::factory()->create(['role' => 'admin']);
    $rejected = User::factory()->adminRejected()->create();

    $response = $this->post(route('login.store'), [
        'email' => $rejected->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'Your admin account request was declined.',
    ]);

    $this->assertGuest();
});

test('a pending administrator is blocked from web and api requests', function () {
    User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->adminPending()->create();
    $token = $pending->createToken('test')->plainTextToken;

    $this->actingAs($pending)
        ->get('/'.$pending->currentTeam->slug.'/dashboard')
        ->assertRedirect(route('login'));

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/me')
        ->assertForbidden()
        ->assertJsonPath('message', 'Your admin account is waiting for approval by an existing administrator.');
});

test('an approved administrator can log in and open the approvals page', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', ['current_team' => $admin->currentTeam->slug]));

    $this->get(route('admin-approvals.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertOk();
});

test('a non administrator cannot view or act on admin approvals', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $pending = User::factory()->adminPending()->create();

    $this->actingAs($citizen)
        ->get(route('admin-approvals.index', ['current_team' => $citizen->currentTeam->slug]))
        ->assertForbidden();

    $this->actingAs($citizen)
        ->patch(route('admin-approvals.approve', [
            'current_team' => $citizen->currentTeam->slug,
            'user' => $pending->id,
        ]))
        ->assertForbidden();

    expect($pending->fresh()->admin_status)->toBe(User::ADMIN_STATUS_PENDING);
});

test('an administrator cannot approve their own account', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->patch(route('admin-approvals.approve', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $admin->id,
        ]))
        ->assertStatus(422);

    expect($admin->fresh()->admin_status)->toBe(User::ADMIN_STATUS_APPROVED);
});

test('the first ever registrant becomes an approved administrator', function () {
    expect(User::query()->count())->toBe(0);

    $this->post('/register', registrationPayload());

    $registrant = User::where('email', 'maria.santos@example.com')->firstOrFail();

    expect($registrant->role)->toBe('admin')
        ->and($registrant->admin_status)->toBe(User::ADMIN_STATUS_APPROVED)
        ->and($registrant->approved_at)->not->toBeNull()
        ->and($registrant->personalTeam())->not->toBeNull();

    $this->assertAuthenticatedAs($registrant);
});

test('an administrator can approve a request and it is audited and emailed', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->adminPending()->create();

    $this->actingAs($admin)
        ->patch(route('admin-approvals.approve', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $pending->id,
        ]))
        ->assertRedirect();

    $pending->refresh();

    expect($pending->admin_status)->toBe(User::ADMIN_STATUS_APPROVED)
        ->and($pending->approved_by)->toBe($admin->id)
        ->and($pending->approved_at)->not->toBeNull()
        ->and($pending->personalTeam())->not->toBeNull();

    expect(UserChangeAudit::where('action', 'admin_approved')
        ->where('actor_id', $admin->id)
        ->where('target_id', $pending->id)
        ->exists())->toBeTrue();

    Mail::assertSent(AdminAccountApprovedMail::class, fn ($mail): bool => $mail->hasTo($pending->email));
});

test('rejecting a request requires a reason and keeps the record', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->adminPending()->create();

    $this->actingAs($admin)
        ->patch(route('admin-approvals.reject', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $pending->id,
        ]), [])
        ->assertSessionHasErrors('reason');

    expect($pending->fresh()->admin_status)->toBe(User::ADMIN_STATUS_PENDING);

    $this->actingAs($admin)
        ->patch(route('admin-approvals.reject', [
            'current_team' => $admin->currentTeam->slug,
            'user' => $pending->id,
        ]), ['reason' => 'Not a CDRRMO staff member.'])
        ->assertRedirect();

    $pending->refresh();

    expect($pending->admin_status)->toBe(User::ADMIN_STATUS_REJECTED)
        ->and($pending->approved_by)->toBe($admin->id)
        ->and($pending->rejected_reason)->toBe('Not a CDRRMO staff member.');

    expect(UserChangeAudit::where('action', 'admin_rejected')
        ->where('target_id', $pending->id)
        ->exists())->toBeTrue();

    Mail::assertSent(AdminAccountRejectedMail::class, fn ($mail): bool => $mail->hasTo($pending->email));
});

test('the mobile api cannot create administrators or set approval fields', function () {
    config(['registration.otp_required' => false]);

    $this->postJson('/api/register', [
        'name' => 'Mobile User',
        'email' => 'mobile@gmail.com',
        'phone' => '09171234568',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'admin',
        'admin_status' => 'approved',
    ])->assertUnprocessable();

    expect(User::where('email', 'mobile@gmail.com')->exists())->toBeFalse();

    $this->postJson('/api/register', [
        'name' => 'Mobile User',
        'email' => 'mobile@gmail.com',
        'phone' => '09171234568',
        'password' => 'password',
        'password_confirmation' => 'password',
        'admin_status' => 'pending',
        'approved_by' => 1,
    ])->assertCreated();

    $citizen = User::where('email', 'mobile@gmail.com')->firstOrFail();

    expect($citizen->role)->toBe('citizen')
        ->and($citizen->admin_status)->toBe(User::ADMIN_STATUS_APPROVED)
        ->and($citizen->approved_by)->toBeNull();
});

test('role and admin status cannot be mass assigned through web registration or the profile', function () {
    User::factory()->create(['role' => 'admin']);

    $this->post('/register', registrationPayload([
        'role' => 'citizen',
        'admin_status' => 'approved',
        'approved_at' => now()->toDateTimeString(),
        'is_active' => false,
    ]));

    $registrant = User::where('email', 'maria.santos@example.com')->firstOrFail();

    expect($registrant->role)->toBe('admin')
        ->and($registrant->admin_status)->toBe(User::ADMIN_STATUS_PENDING)
        ->and($registrant->approved_at)->toBeNull()
        ->and($registrant->is_active)->toBeTrue();

    $registrant->forceFill([
        'admin_status' => User::ADMIN_STATUS_APPROVED,
        'approved_at' => now(),
    ])->save();

    $this->actingAs($registrant);

    $this->patch('/settings/profile', [
        'name' => 'Maria Santos',
        'email' => $registrant->email,
        'role' => 'admin',
        'admin_status' => 'approved',
    ])->assertRedirect();

    expect($registrant->fresh()->role)->toBe('admin')
        ->and($registrant->fresh()->admin_status)->toBe(User::ADMIN_STATUS_APPROVED);
});

test('registration is rate limited per ip address', function () {
    User::factory()->create(['role' => 'admin']);

    foreach (range(1, 5) as $index) {
        $this->post('/register', registrationPayload([
            'email' => "admin{$index}@example.com",
            'phone' => '0917123456'.$index,
        ]));
    }

    $this->post('/register', registrationPayload([
        'email' => 'blocked@example.com',
        'phone' => '09171234569',
    ]))->assertStatus(429);

    expect(User::where('email', 'blocked@example.com')->exists())->toBeFalse();
});
