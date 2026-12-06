<?php

use App\Models\Advisory;
use App\Models\Barangay;
use App\Models\User;

function advisoryBearer(User $user): string
{
    return $user->createToken('advisory-test')->plainTextToken;
}

test('guests cannot read advisories', function () {
    $this->getJson('/api/advisories')->assertUnauthorized();
});

test('the app lists only active, non-expired advisories newest first', function () {
    $admin = User::factory()->create();
    $barangay = Barangay::create([
        'name' => 'Bulanao',
        'latitude' => 17.4100,
        'longitude' => 121.4400,
    ]);

    Advisory::factory()->create([
        'title' => 'Older advisory',
        'published_at' => now()->subDays(2),
        'created_by' => $admin->id,
        'barangay_id' => $barangay->id,
        'severity' => 'warning',
    ]);

    Advisory::factory()->create([
        'title' => 'Newest advisory',
        'published_at' => now()->subHour(),
        'created_by' => $admin->id,
        'severity' => 'critical',
    ]);

    Advisory::factory()->expired()->create(['created_by' => $admin->id]);
    Advisory::factory()->archived()->create(['created_by' => $admin->id]);
    Advisory::factory()->create([
        'published_at' => now()->addHour(),
        'created_by' => $admin->id,
    ]);

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories')
        ->assertOk()
        ->assertJsonCount(2, 'advisories')
        ->assertJsonPath('advisories.0.title', 'Newest advisory')
        ->assertJsonPath('advisories.0.severity', 'critical')
        ->assertJsonPath('advisories.1.title', 'Older advisory')
        ->assertJsonPath('advisories.1.barangay', 'Bulanao')
        ->assertJsonStructure([
            'advisories' => [[
                'id',
                'title',
                'message',
                'severity',
                'barangay_id',
                'barangay',
                'published_at',
                'expires_at',
                'is_active',
                'created_by',
            ]],
        ]);
});

test('a single active advisory can be shown', function () {
    $admin = User::factory()->create();
    $advisory = Advisory::factory()->create([
        'title' => 'Power interruption',
        'severity' => 'info',
        'created_by' => $admin->id,
    ]);

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories/'.$advisory->id)
        ->assertOk()
        ->assertJsonPath('advisory.id', $advisory->id)
        ->assertJsonPath('advisory.title', 'Power interruption')
        ->assertJsonPath('advisory.severity', 'info')
        ->assertJsonPath('advisory.is_active', true);
});

test('expired or archived advisories cannot be shown', function () {
    $admin = User::factory()->create();

    $expired = Advisory::factory()->expired()->create(['created_by' => $admin->id]);
    $archived = Advisory::factory()->archived()->create(['created_by' => $admin->id]);

    $citizen = User::factory()->create(['role' => 'citizen']);
    $token = advisoryBearer($citizen);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/advisories/'.$expired->id)
        ->assertNotFound();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/advisories/'.$archived->id)
        ->assertNotFound();
});

test('a citizen with no barangay sees all active advisories', function () {
    $admin = User::factory()->create();
    $barangay = Barangay::create([
        'name' => 'Bulanao',
        'latitude' => 17.4100,
        'longitude' => 121.4400,
    ]);

    Advisory::factory()->create([
        'title' => 'Targeted advisory',
        'published_at' => now()->subHour(),
        'created_by' => $admin->id,
        'barangay_id' => $barangay->id,
    ]);

    $citizen = User::factory()->create(['role' => 'citizen', 'barangay_id' => null]);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories')
        ->assertOk()
        ->assertJsonCount(1, 'advisories')
        ->assertJsonPath('advisories.0.title', 'Targeted advisory')
        ->assertJsonPath('advisories.0.barangay_name', 'Bulanao');
});

test('a citizen in another barangay still sees advisories for other barangays', function () {
    $admin = User::factory()->create();
    $other = Barangay::create(['name' => 'Other', 'latitude' => 17.4, 'longitude' => 121.4]);
    $own = Barangay::create(['name' => 'Own', 'latitude' => 17.5, 'longitude' => 121.5]);

    Advisory::factory()->create([
        'title' => 'Other barangay advisory',
        'published_at' => now()->subHour(),
        'created_by' => $admin->id,
        'barangay_id' => $other->id,
    ]);

    $citizen = User::factory()->create(['role' => 'citizen', 'barangay_id' => $own->id]);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories')
        ->assertOk()
        ->assertJsonCount(1, 'advisories')
        ->assertJsonPath('advisories.0.title', 'Other barangay advisory');
});

test('expired and inactive advisories are hidden', function () {
    $admin = User::factory()->create();
    Advisory::factory()->expired()->create(['created_by' => $admin->id]);
    Advisory::factory()->archived()->create(['created_by' => $admin->id]);

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories')
        ->assertOk()
        ->assertJsonCount(0, 'advisories');
});

test('future-published advisories are hidden', function () {
    $admin = User::factory()->create();
    Advisory::factory()->create([
        'published_at' => now()->addHour(),
        'created_by' => $admin->id,
    ]);

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.advisoryBearer($citizen))
        ->getJson('/api/advisories')
        ->assertOk()
        ->assertJsonCount(0, 'advisories');
});
