<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\PcrCrew;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\PcrVitalSign;
use App\Models\User;

function pcrToken(User $user): string
{
    return $user->createToken('pcr-test')->plainTextToken;
}

test('a responder can submit the patient care report for an assigned incident', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $hospital = Hospital::create([
        'name' => 'Kalinga Provincial Hospital',
        'address' => 'Bulanao, Tabuk City',
    ]);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
        'caller_name' => 'Dispatch Desk',
        'scene_location' => 'Bulanao Road',
        'reported_at' => now()->subMinutes(40),
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.pcrToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', [
            'date' => now()->toDateString(),
            'time_called' => '09:00',
            'time_arrived' => '09:07',
            'place' => 'Bulanao Road, Tabuk City',
            'vehicle' => 'Ambulance 01',
            'name' => 'Jomar T. Bumidang',
            'civil' => 'married',
            'age' => 34,
            'gender' => 'male',
            'religion' => 'Catholic',
            'address' => 'Purok 4, Bulanao',
            'condition' => 'stable',
            'signs' => 'Conscious and oriented',
            'allergies' => 'Penicillin',
            'medication' => 'Paracetamol',
            'past' => 'Hypertension',
            'intake' => 'Lunch at noon',
            'events' => 'Collided with a tricycle',
            'remarks' => 'Stabilised on scene.',
            'injuries' => ['Abrasion', 'Contusion'],
            'interventions' => 'C-collar, Wound cleaning',
            'vs_time' => '09:10',
            'bp' => '120/80',
            'pr' => 88,
            'rr' => 18,
            'temp' => 36.8,
            'spo2' => 97,
            'gcs' => 15,
            'hospital' => 'Kalinga Provincial Hospital',
            'received_by' => 'ER Nurse',
            'endorse_time' => '09:45',
            'refusal_name' => 'None',
            'refusal_reason' => '',
            'team_leader' => 'Demo Responder',
            'crew' => ['Demo Responder', ['name' => 'Juan Driver', 'role' => 'driver']],
        ]);

    $response->assertCreated()
        ->assertJsonPath('incident.id', $incident->id)
        ->assertJsonStructure(['message', 'pcr_report_id', 'pcr_patient_id', 'incident']);

    $report = PcrReport::query()->where('incident_id', $incident->id)->firstOrFail();
    $patient = PcrPatient::query()->where('pcr_report_id', $report->id)->firstOrFail();

    expect($report->status)->toBe('submitted')
        ->and($report->vehicle)->toBe('Ambulance 01')
        ->and($report->scene_location)->toBe('Bulanao Road, Tabuk City')
        ->and($report->time_of_call)->toBe('09:00:00')
        ->and($report->time_arrived_scene)->toBe('09:07:00')
        ->and($report->endorsed_hospital_id)->toBe($hospital->id)
        ->and($report->received_by)->toBe('ER Nurse')
        ->and($report->noted_by_team_leader)->toBe('Demo Responder')
        ->and($report->submitted_by)->toBe($responder->id)
        ->and($report->submitted_at)->not->toBeNull();

    expect($patient->name)->toBe('Jomar T. Bumidang')
        ->and($patient->civil_status)->toBe('married')
        ->and($patient->age)->toBe(34)
        ->and($patient->gender)->toBe('male')
        ->and($patient->address)->toBe('Purok 4, Bulanao')
        ->and($patient->condition_status)->toBe('stable')
        ->and($patient->refusal_name)->toBe('None')
        ->and($patient->religion)->toBe('Catholic')
        ->and($patient->allergies)->toBe('Penicillin')
        ->and($patient->signs_symptoms)->toBe('Conscious and oriented')
        ->and($patient->hospital ?? null)->toBeNull();

    // Sensitive health fields stay encrypted at rest.
    $this->assertDatabaseMissing('pcr_patients', ['allergies' => 'Penicillin']);
    $this->assertDatabaseMissing('pcr_patients', ['religion' => 'Catholic']);

    expect($patient->injuries()->orderBy('name')->pluck('name')->all())
        ->toBe(['Abrasion', 'Contusion']);

    expect($patient->interventions()->orderBy('name')->pluck('name')->all())
        ->toBe(['C-collar', 'Wound cleaning']);

    $vital = PcrVitalSign::query()->where('pcr_patient_id', $patient->id)->firstOrFail();

    expect($vital->bp)->toBe('120/80')
        ->and($vital->pulse)->toBe(88)
        ->and($vital->respiration)->toBe(18)
        ->and((float) $vital->temp)->toBe(36.8)
        ->and($vital->spo2)->toBe(97)
        ->and($vital->gcs)->toBe(15)
        ->and($vital->recorded_time)->toBe('09:10:00');

    $crew = PcrCrew::query()->where('pcr_report_id', $report->id)->orderBy('id')->get();

    expect($crew)->toHaveCount(2)
        ->and($crew[0]->name)->toBe('Demo Responder')
        ->and($crew[0]->crew_role)->toBe('responder')
        ->and($crew[1]->name)->toBe('Juan Driver')
        ->and($crew[1]->crew_role)->toBe('driver');
});

test('resubmitting the report replaces the existing pcr rows', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'transported',
    ]);

    $token = pcrToken($responder);
    $payload = [
        'name' => 'First Patient',
        'injuries' => ['Bleeding'],
        'crew' => ['Demo Responder'],
    ];

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/pcr', $payload)
        ->assertCreated();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/incidents/'.$incident->id.'/pcr', [
            'name' => 'Corrected Patient',
            'injuries' => ['Fracture'],
        ])
        ->assertCreated();

    expect(PcrReport::query()->where('incident_id', $incident->id)->count())->toBe(1)
        ->and(PcrPatient::query()->count())->toBe(1)
        ->and(PcrPatient::query()->value('name'))->toBe('Corrected Patient')
        ->and(PcrCrew::query()->count())->toBe(0);
});

test('the pcr endpoint requires the incident to be assigned to the responder', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $other = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $other->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.pcrToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', ['name' => 'Patient'])
        ->assertForbidden();

    expect(PcrReport::query()->count())->toBe(0);
});

test('a citizen cannot submit a patient care report', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $citizen->id,
        'status' => 'dispatched',
    ]);

    $this->withHeader('Authorization', 'Bearer '.pcrToken($citizen))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', ['name' => 'Patient'])
        ->assertForbidden();
});

test('the pcr endpoint validates the required patient name', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create(['assigned_user_id' => $responder->id]);

    $this->withHeader('Authorization', 'Bearer '.pcrToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', ['age' => 30])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

test('the pcr endpoint accepts crew, injuries and interventions sent as strings', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.pcrToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', [
            'name' => 'Patient',
            'injuries' => "Abrasion, Contusion; Laceration\nBurn",
            'interventions' => 'C-collar; Wound cleaning, Oxygen',
            'crew' => 'Juan Dela Cruz, Maria Santos',
        ]);

    $response->assertCreated();

    $report = PcrReport::query()->where('incident_id', $incident->id)->firstOrFail();
    $patient = PcrPatient::query()->where('pcr_report_id', $report->id)->firstOrFail();

    expect($patient->injuries()->orderBy('name')->pluck('name')->all())
        ->toBe(['Abrasion', 'Burn', 'Contusion', 'Laceration']);

    expect($patient->interventions()->orderBy('name')->pluck('name')->all())
        ->toBe(['C-collar', 'Oxygen', 'Wound cleaning']);

    $crew = PcrCrew::query()->where('pcr_report_id', $report->id)->orderBy('id')->get();

    expect($crew)->toHaveCount(2)
        ->and($crew[0]->name)->toBe('Juan Dela Cruz')
        ->and($crew[1]->name)->toBe('Maria Santos');
});

test('the pcr endpoint accepts crew, injuries and interventions sent as arrays', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.pcrToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/pcr', [
            'name' => 'Patient',
            'injuries' => ['Abrasion', 'Contusion'],
            'interventions' => ['C-collar', 'Wound cleaning'],
            'crew' => ['Demo Responder', ['name' => 'Juan Driver', 'role' => 'driver']],
        ]);

    $response->assertCreated();

    $report = PcrReport::query()->where('incident_id', $incident->id)->firstOrFail();
    $patient = PcrPatient::query()->where('pcr_report_id', $report->id)->firstOrFail();

    expect($patient->injuries()->orderBy('name')->pluck('name')->all())
        ->toBe(['Abrasion', 'Contusion']);

    expect($patient->interventions()->orderBy('name')->pluck('name')->all())
        ->toBe(['C-collar', 'Wound cleaning']);

    $crew = PcrCrew::query()->where('pcr_report_id', $report->id)->orderBy('id')->get();

    expect($crew)->toHaveCount(2)
        ->and($crew[0]->name)->toBe('Demo Responder')
        ->and($crew[1]->name)->toBe('Juan Driver');
});
