<?php

use App\Models\Barangay;
use App\Models\Incident;
use App\Models\ResponderTeam;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function mediaBearer(User $user): string
{
    return $user->createToken('incident-media-test')->plainTextToken;
}

test('a citizen can attach a voice recording that is stored on the private disk', function () {
    Storage::fake('local');
    Storage::fake('public');

    ResponderTeam::create(['name' => 'Alpha Team', 'status' => 'available']);
    Barangay::create(['name' => 'Bulanao', 'latitude' => 17.4100, 'longitude' => 121.4400]);

    $citizen = User::factory()->create(['role' => 'citizen']);

    $response = $this->withHeader('Authorization', 'Bearer '.mediaBearer($citizen))
        ->post('/api/incidents', [
            'latitude' => '17.4136',
            'longitude' => '121.4444',
            'accident_type' => 'motorcycle_collision',
            'severity' => 'life_threatening',
            'story' => 'Two riders are down on the highway.',
            'voice_transcript' => 'Please hurry, one rider is unconscious.',
            'voice' => UploadedFile::fake()->create('report.m4a', 900, 'audio/mp4'),
        ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('voice_transcript', 'Please hurry, one rider is unconscious.')
        ->assertJsonStructure(['photo_url', 'voice_url', 'suggested_equipment']);

    $incident = Incident::query()->firstOrFail();

    expect($incident->voice_audio_path)->not->toBeNull();
    Storage::disk('local')->assertExists($incident->voice_audio_path);
});

test('a file that is not a recording or is too large is rejected', function () {
    Storage::fake('local');

    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.mediaBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => '17.4136',
            'longitude' => '121.4444',
            'accident_type' => 'other',
            'severity' => 'minor',
            'voice' => UploadedFile::fake()->create('report.pdf', 200, 'application/pdf'),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['voice']);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.mediaBearer($citizen))
        ->postJson('/api/incidents', [
            'latitude' => '17.4136',
            'longitude' => '121.4444',
            'accident_type' => 'other',
            'severity' => 'minor',
            'voice' => UploadedFile::fake()->create('report.mp3', 11000, 'audio/mpeg'),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['voice']);

    expect(Incident::query()->count())->toBe(0);
});

test('only the reporter, the accepted responder and admins may stream the attachments', function () {
    Storage::fake('local');
    Storage::disk('local')->put('incident-photos/scene.jpg', 'photo-bytes');
    Storage::disk('local')->put('incident-voice/report.m4a', 'voice-bytes');

    $owner = User::factory()->create(['role' => 'citizen']);
    $stranger = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $otherResponder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $admin = User::factory()->create(['role' => 'admin']);

    $incident = Incident::factory()->create([
        'reporter_id' => $owner->id,
        'assigned_user_id' => $responder->id,
        'status' => 'en_route',
        'photo_path' => 'incident-photos/scene.jpg',
        'voice_audio_path' => 'incident-voice/report.m4a',
    ]);

    $photoUrl = '/api/incidents/'.$incident->id.'/photo';
    $voiceUrl = '/api/incidents/'.$incident->id.'/voice';

    $this->withHeader('Authorization', 'Bearer '.mediaBearer($owner))
        ->get($photoUrl)
        ->assertOk()
        ->assertStreamedContent('photo-bytes');

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.mediaBearer($responder))
        ->get($voiceUrl)
        ->assertOk()
        ->assertStreamedContent('voice-bytes');

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.mediaBearer($admin))
        ->get($photoUrl)
        ->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.mediaBearer($stranger))
        ->get($photoUrl)
        ->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.mediaBearer($otherResponder))
        ->get($voiceUrl)
        ->assertForbidden();
});

test('the incident json returns the authorized media urls', function () {
    Storage::fake('local');

    $owner = User::factory()->create(['role' => 'citizen']);

    $incident = Incident::factory()->create([
        'reporter_id' => $owner->id,
        'photo_path' => 'incident-photos/scene.jpg',
        'voice_audio_path' => 'incident-voice/report.m4a',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.mediaBearer($owner))
        ->getJson('/api/incidents/'.$incident->id);

    $response->assertOk()
        ->assertJsonPath('photo_url', route('api.incidents.photo', ['incident' => $incident->id]))
        ->assertJsonPath('voice_url', route('api.incidents.voice', ['incident' => $incident->id]));
});

test('a broadcast incident hides the reporter details until a responder accepts it', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
    ]);
    $barangay = Barangay::create(['name' => 'Bulanao', 'latitude' => 17.41, 'longitude' => 121.44]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'caller_phone' => '09170000000',
        'cause_of_incident' => 'Rider thrown from the bike.',
        'status' => 'new',
        'assigned_user_id' => null,
        'barangay_id' => $barangay->id,
        'photo_path' => 'incident-photos/scene.jpg',
    ]);

    $token = mediaBearer($responder);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonPath('alerts.0.approximate_location', 'Bulanao')
        ->assertJsonMissingPath('alerts.0.caller_phone')
        ->assertJsonMissingPath('alerts.0.caller_name')
        ->assertJsonMissingPath('alerts.0.description')
        ->assertJsonMissingPath('alerts.0.photo_url');

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/accept')
        ->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/responder/alerts')
        ->assertOk()
        ->assertJsonPath('alerts.0.is_available', false)
        ->assertJsonPath('alerts.0.caller_phone', '09170000000')
        ->assertJsonPath('alerts.0.description', 'Rider thrown from the bike.');
});

test('suggested equipment follows the accident type and severity', function () {
    $owner = User::factory()->create(['role' => 'citizen']);

    $incident = Incident::factory()->create([
        'reporter_id' => $owner->id,
        'accident_type' => 'motorcycle_collision',
        'severity' => 'life_threatening',
    ]);

    $this->withHeader('Authorization', 'Bearer '.mediaBearer($owner))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('suggested_equipment', [
            'spine board',
            'cervical collar',
            'bleeding control kit',
            'oxygen',
            'splints',
            'stretcher',
            'extra ambulance',
            'helmet removal kit',
            'extrication tools',
        ]);
});

test('the admin incident page shows the report details and suggested equipment', function () {
    $admin = User::factory()->create();

    $incident = Incident::factory()->create([
        'accident_type' => 'vehicle_collision',
        'severity' => 'serious',
        'cause_of_incident' => 'A van and a tricycle collided.',
    ]);

    $this->actingAs($admin)
        ->get(route('incidents.show', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/show')
            ->where('incident.referenceNo', $incident->reference_no)
            ->where('incident.description', 'A van and a tricycle collided.')
            ->where('incident.photoUrl', null)
            ->where('incident.voiceUrl', null)
            ->where('incident.suggestedEquipment', [
                'spine board',
                'cervical collar',
                'bleeding control kit',
                'splints',
                'stretcher',
                'extrication tools',
                'glass blanket',
            ]),
        );
});
