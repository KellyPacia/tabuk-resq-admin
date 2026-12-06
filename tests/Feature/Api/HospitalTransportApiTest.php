<?php

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\User;

function hospitalTransportToken(User $user): string
{
    return $user->createToken('hospital-transport-test')->plainTextToken;
}

test('an inactive hospital cannot be chosen as the destination', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);
    $hospital = Hospital::factory()->inactive()->create(['name' => 'Closed Hospital']);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.hospitalTransportToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', [
            'status' => 'transported',
            'hospital_id' => $hospital->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['hospital_id']);

    expect($incident->refresh()->status)->toBe('on_scene');
});

test('transporting without any hospital on record fails with a clear message', function () {
    $responder = User::factory()->create(['role' => 'citizen', 'responder_status' => 'approved']);

    $incident = Incident::factory()->create([
        'assigned_user_id' => $responder->id,
        'status' => 'on_scene',
    ]);

    $this->withHeader('Authorization', 'Bearer '.hospitalTransportToken($responder))
        ->postJson('/api/incidents/'.$incident->id.'/status', ['status' => 'transported'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'No active hospital is on record.')
        ->assertJsonValidationErrors(['hospital_id']);

    expect($incident->refresh()->status)->toBe('on_scene');
});
