<?php

use App\Models\DeviceToken;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\User;
use App\Support\Push\PushMessenger;
use Inertia\Testing\AssertableInertia as Assert;

function casualtyToken(User $user): string
{
    return $user->createToken('casualty-test')->plainTextToken;
}

function reportPayload(array $overrides = []): array
{
    return array_merge([
        'latitude' => 17.4100,
        'longitude' => 121.4400,
        'accident_type' => 'vehicle_collision',
        'severity' => 'serious',
        'story' => 'Two vehicles collided at the junction.',
    ], $overrides);
}

test('the citizen sees the hospital and disposition once the patient is transported, without PCR data', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'address' => 'Bulanao, Tabuk City',
        'latitude' => 17.4321,
        'longitude' => 121.4455,
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', [
            'status' => 'transported',
            'hospital_id' => $hospital->id,
        ])
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $response = $this->withHeader('Authorization', 'Bearer '.casualtyToken($citizen))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('hospital.id', $hospital->id)
        ->assertJsonPath('hospital.name', 'Kalinga Provincial Hospital')
        ->assertJsonPath('hospital.address', 'Bulanao, Tabuk City')
        ->assertJsonPath('disposition', 'Patient taken to Kalinga Provincial Hospital');

    $payload = $response->json();

    expect($payload)->not->toHaveKey('pcr')
        ->and($payload['hospital'])->not->toHaveKey('phone')
        ->and($payload['hospital'])->not->toHaveKey('latitude')
        ->and($payload)->not->toHaveKey('patients');
});

test('a resolved incident stays readable by its reporter for at least 24 hours', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $hospital = Hospital::create([
        'name' => 'Tabuk City Hospital',
        'latitude' => 17.4200,
        'longitude' => 121.4500,
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'transported',
        'hospital_id' => $hospital->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'resolved'])
        ->assertOk();

    $this->travel(25)->hours();

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($citizen))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('hospital.name', 'Tabuk City Hospital')
        ->assertJsonPath('disposition', 'Patient taken to Tabuk City Hospital');
});

test('a responder can set the receiving hospital before completing and the citizen is notified', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'address' => 'Bulanao, Tabuk City',
        'latitude' => 17.4321,
        'longitude' => 121.4455,
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    DeviceToken::create([
        'user_id' => $citizen->id,
        'token' => 'citizen-token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    $pushed = [];

    $this->mock(PushMessenger::class, function ($mock) use (&$pushed): void {
        $mock->shouldReceive('send')
            ->once()
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data) use (&$pushed): array {
                $pushed[] = [$tokens, $title, $body, $data];

                return [];
            });
    });

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($responder))
        ->patchJson('/api/incidents/'.$incident->id.'/hospital', ['hospital_id' => $hospital->id])
        ->assertOk()
        ->assertJsonPath('hospital.name', 'Kalinga Provincial Hospital');

    expect($incident->refresh()->hospital_id)->toBe($hospital->id)
        ->and($pushed)->toHaveCount(1)
        ->and($pushed[0][2])->toBe('Patient is being taken to Kalinga Provincial Hospital')
        ->and($pushed[0][3]['type'])->toBe('hospital_assigned');

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($citizen))
        ->getJson('/api/incidents/'.$incident->id)
        ->assertOk()
        ->assertJsonPath('hospital.name', 'Kalinga Provincial Hospital')
        ->assertJsonPath('disposition', 'Patient taken to Kalinga Provincial Hospital');
});

test('a stranger cannot set the hospital of someone else’s incident', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);
    $stranger = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'latitude' => 17.4321,
        'longitude' => 121.4455,
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($stranger))
        ->patchJson('/api/incidents/'.$incident->id.'/hospital', ['hospital_id' => $hospital->id])
        ->assertForbidden();
});

test('casualties_count is accepted when a citizen files a report', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($citizen))
        ->postJson('/api/incidents', reportPayload(['casualties_count' => 3]))
        ->assertCreated()
        ->assertJsonPath('casualties_count', 3);

    expect(Incident::query()->latest('id')->firstOrFail()->casualties_count)->toBe(3);
});

test('an sos report may omit casualties_count', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($citizen))
        ->postJson('/api/incidents', reportPayload(['is_sos' => true]))
        ->assertCreated()
        ->assertJsonPath('casualties_count', null);
});

test('the assigned responder can correct the casualty count and it is noted on the timeline', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
        'casualties_count' => 1,
    ]);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($responder))
        ->patchJson('/api/incidents/'.$incident->id.'/casualties', ['casualties_count' => 3])
        ->assertOk()
        ->assertJsonPath('casualties_count', 3);

    expect($incident->refresh()->casualties_count)->toBe(3)
        ->and($incident->statusHistory()->latest('id')->firstOrFail()->note)->toBe('Casualties updated: 3');
});

test('only the assigned responder or an admin may correct the casualty count', function () {
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);
    $stranger = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
    ]);
    $admin = User::factory()->create(['role' => 'admin']);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($stranger))
        ->patchJson('/api/incidents/'.$incident->id.'/casualties', ['casualties_count' => 2])
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.casualtyToken($admin))
        ->patchJson('/api/incidents/'.$incident->id.'/casualties', ['casualties_count' => 2])
        ->assertOk()
        ->assertJsonPath('casualties_count', 2);
});

test('a duplicate report with a larger casualty count updates the existing incident', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $token = casualtyToken($citizen);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents', reportPayload(['casualties_count' => 1]))
        ->assertCreated();

    $incident = Incident::query()->latest('id')->firstOrFail();

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents', reportPayload([
            'latitude' => 17.4101,
            'longitude' => 121.4401,
            'casualties_count' => 4,
        ]))
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('casualties_count', 4);

    expect(Incident::query()->count())->toBe(1)
        ->and($incident->refresh()->casualties_count)->toBe(4);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents', reportPayload([
            'latitude' => 17.4101,
            'longitude' => 121.4401,
            'casualties_count' => 2,
        ]))
        ->assertOk();

    expect($incident->refresh()->casualties_count)->toBe(4);
});

test('the admin incident page exposes the casualty and PCR patient counts', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $incident = Incident::factory()->create([
        'casualties_count' => 4,
    ]);

    $report = PcrReport::create([
        'incident_id' => $incident->id,
        'status' => 'submitted',
    ]);

    PcrPatient::create(['pcr_report_id' => $report->id, 'name' => 'Juan Dela Cruz']);
    PcrPatient::create(['pcr_report_id' => $report->id, 'name' => 'Maria Santos']);

    $this->actingAs($admin)
        ->get(route('incidents.show', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/show')
            ->where('incident.casualtiesCount', 4)
            ->where('incident.pcrPatientsCount', 2),
        );
});
