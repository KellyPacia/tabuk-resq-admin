<?php

use App\Models\Barangay;
use App\Models\Incident;
use App\Models\ResponderTeam;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function apiBearer(User $user): string
{
    return $user->createToken('api-test')->plainTextToken;
}

test('a citizen can file an incident with a photo from the app', function () {
    Storage::fake('local');

    $team = ResponderTeam::create(['name' => 'Alpha Team', 'status' => 'available']);
    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create([
        'role' => 'citizen',
        'name' => 'Maria Citizen',
        'phone' => '09171234567',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.apiBearer($citizen))
        ->post('/api/incidents', [
            'latitude' => '17.4136',
            'longitude' => '121.4444',
            'is_sos' => '1',
            'accident_type' => 'motorcycle_collision',
            'severity' => 'serious',
            'story' => 'Two motorcycles collided near the barangay hall.',
            'photo' => UploadedFile::fake()->createWithContent(
                'scene.jpg',
                base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q=='),
            ),
        ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonStructure([
            'id',
            'reference_no',
            'accident_type',
            'severity',
            'status',
            'latitude',
            'longitude',
            'scene_location',
            'caller_phone',
            'is_sos',
            'reported_at',
        ])
        ->assertJsonPath('status', 'new')
        ->assertJsonPath('accident_type', 'motorcycle_collision')
        ->assertJsonPath('severity', 'serious')
        ->assertJsonPath('is_sos', true)
        ->assertJsonPath('caller_phone', '09171234567')
        ->assertJsonPath('scene_location', 'Bulanao');

    expect($response->json('reference_no'))->toMatch('/^RQ-\d{4}-\d{4}$/');
    expect((float) $response->json('latitude'))->toBe(17.4136);

    $incident = Incident::query()->firstOrFail();

    expect($incident->reporter_id)->toBe($citizen->id)
        ->and($incident->team_id)->toBe($team->id)
        ->and($incident->caller_name)->toBe('Maria Citizen')
        ->and($incident->source)->toBe('mobile_app')
        ->and($incident->incident_category)->toBe('road_accident')
        ->and($incident->cause_of_incident)->toBe('Two motorcycles collided near the barangay hall.')
        ->and($incident->barangay_id)->toBe(Barangay::query()->value('id'));

    expect($incident->photo_path)->not->toBeNull();
    Storage::disk('local')->assertExists($incident->photo_path);
});

test('incident filing returns json validation errors', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.apiBearer($citizen))
        ->postJson('/api/incidents', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['latitude', 'longitude', 'accident_type', 'severity']);
});

test('a citizen can only view their own reports', function () {
    $owner = User::factory()->create(['role' => 'citizen']);
    $other = User::factory()->create(['role' => 'citizen']);

    $incident = Incident::factory()->create(['reporter_id' => $owner->id, 'status' => 'dispatched']);
    $foreign = Incident::factory()->create(['reporter_id' => $other->id]);

    $this->withHeader('Authorization', 'Bearer '.apiBearer($owner))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('id', $incident->id)
        ->assertJsonPath('status', 'dispatched')
        ->assertJsonPath('accident_type', $incident->accident_type)
        ->assertJsonPath('severity', $incident->severity);

    $this->withHeader('Authorization', 'Bearer '.apiBearer($owner))
        ->getJson('/api/incidents/'.$foreign->id)
        ->assertForbidden();
});

test('a responder can only view incidents assigned to them', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $otherResponder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $assigned = Incident::factory()->create(['assigned_user_id' => $responder->id]);
    $notAssigned = Incident::factory()->create(['assigned_user_id' => $otherResponder->id]);

    $this->withHeader('Authorization', 'Bearer '.apiBearer($responder))
        ->getJson('/api/incidents/'.$assigned->id)
        ->assertOk();

    $this->withHeader('Authorization', 'Bearer '.apiBearer($responder))
        ->getJson('/api/incidents/'.$notAssigned->id)
        ->assertForbidden();
});
