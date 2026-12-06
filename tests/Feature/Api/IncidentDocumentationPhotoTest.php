<?php

use App\Models\Incident;
use App\Models\IncidentPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function docBearer(User $user): string
{
    return $user->createToken('doc-photo-test')->plainTextToken;
}

test('assigned responder can upload a documentation photo', function () {
    Storage::fake('public');

    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.docBearer($responder))
        ->post('/api/incidents/'.$incident->id.'/photos', [
            'photo' => UploadedFile::fake()->createWithContent('scene.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
            'caption' => 'Scene overview',
        ]);

    $response->assertCreated()
        ->assertJsonPath('caption', 'Scene overview')
        ->assertJsonPath('uploaded_by', $responder->name);

    expect(IncidentPhoto::query()->count())->toBe(1);
    Storage::disk('public')->assertExists(IncidentPhoto::query()->first()->path);
});

test('another responder cannot upload', function () {
    Storage::fake('public');

    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $other = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.docBearer($other))
        ->post('/api/incidents/'.$incident->id.'/photos', [
            'photo' => UploadedFile::fake()->createWithContent('scene.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ])
        ->assertForbidden();
});

test('citizen cannot upload', function () {
    Storage::fake('public');

    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.docBearer($citizen))
        ->post('/api/incidents/'.$incident->id.'/photos', [
            'photo' => UploadedFile::fake()->createWithContent('scene.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ])
        ->assertForbidden();
});

test('wrong file type is rejected', function () {
    Storage::fake('public');

    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.docBearer($responder))
        ->post('/api/incidents/'.$incident->id.'/photos', [
            'photo' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ])
        ->assertStatus(422);
});

test('limit of 15 photos is enforced', function () {
    Storage::fake('public');

    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    for ($i = 0; $i < 15; $i++) {
        IncidentPhoto::create([
            'incident_id' => $incident->id,
            'user_id' => $responder->id,
            'path' => 'incidents/'.$incident->id.'/documentation/'.$i.'.jpg',
        ]);
    }

    $this->withHeader('Authorization', 'Bearer '.docBearer($responder))
        ->post('/api/incidents/'.$incident->id.'/photos', [
            'photo' => UploadedFile::fake()->createWithContent('scene.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ])
        ->assertStatus(422);
});

test('admin can view documentation photos', function () {
    Storage::fake('public');

    $admin = User::factory()->create(['role' => 'admin']);
    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    IncidentPhoto::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'path' => 'incidents/'.$incident->id.'/documentation/x.jpg',
        'caption' => 'Cap',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.docBearer($admin))
        ->get('/api/incidents/'.$incident->id.'/photos');

    $response->assertOk()
        ->assertJsonCount(1, 'photos');
});

test('citizen response does not include documentation_photos', function () {
    Storage::fake('public');

    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    IncidentPhoto::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'path' => 'incidents/'.$incident->id.'/documentation/x.jpg',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.docBearer($citizen))
        ->getJson('/api/incidents/'.$incident->id);

    $response->assertOk();
    $data = $response->json();
    expect(array_key_exists('documentation_photos', $data))->toBeFalse();
});

test('delete photo by uploader', function () {
    Storage::fake('public');

    $responder = User::factory()->create(['role' => 'responder', 'responder_status' => 'approved', 'is_active' => true]);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'dispatched',
    ]);

    Storage::disk('public')->put('incidents/'.$incident->id.'/documentation/x.jpg', 'bytes');

    $photo = IncidentPhoto::create([
        'incident_id' => $incident->id,
        'user_id' => $responder->id,
        'path' => 'incidents/'.$incident->id.'/documentation/x.jpg',
    ]);

    $this->withHeader('Authorization', 'Bearer '.docBearer($responder))
        ->delete('/api/incidents/'.$incident->id.'/photos/'.$photo->id)
        ->assertOk();

    expect(IncidentPhoto::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing('incidents/'.$incident->id.'/documentation/x.jpg');
});
