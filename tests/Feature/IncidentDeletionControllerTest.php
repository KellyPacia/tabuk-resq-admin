<?php

use App\Models\Incident;
use App\Models\IncidentDeletionAudit;
use App\Models\PcrReport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('admin can delete a single incident report', function () {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => 'admin']);
    $citizen = User::factory()->create(['role' => 'citizen']);
    $responder = User::factory()->create([
        'role' => 'citizen', 'responder_status' => 'approved',
        'on_duty' => true, 'duty_status' => 'available',
        'duty_started_at' => now(),
    ]);

    $incident = Incident::factory()->create([
        'reporter_id' => $citizen->id,
        'assigned_user_id' => $responder->id,
        'photo_path' => 'incident-photos/scene.jpg',
    ]);
    Storage::disk('local')->put('incident-photos/scene.jpg', 'photo');

    $this->actingAs($admin)
        ->delete(route('incidents.destroy', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertRedirect();

    expect(Incident::query()->whereKey($incident->id)->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists('incident-photos/scene.jpg'))->toBeFalse()
        ->and($responder->fresh()->on_duty)->toBeFalse();

    $this->assertDatabaseHas('incident_deletion_audits', [
        'actor_id' => $admin->id,
        'incident_id' => $incident->id,
        'reference_no' => $incident->reference_no,
    ]);
});

test('non-admin cannot delete an incident report', function () {
    $citizen = User::factory()->create(['role' => 'citizen']);
    $incident = Incident::factory()->create();

    $this->actingAs($citizen)
        ->delete(route('incidents.destroy', [
            'current_team' => $citizen->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertForbidden();

    expect(Incident::query()->whereKey($incident->id)->exists())->toBeTrue();
});

test('admin can bulk delete selected incidents', function () {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => 'admin']);
    $first = Incident::factory()->create();
    $second = Incident::factory()->create();

    $this->actingAs($admin)
        ->delete(route('incidents.destroy-selected', [
            'current_team' => $admin->currentTeam->slug,
        ]), [
            'ids' => [$first->id, $second->id],
        ])
        ->assertRedirect();

    expect(Incident::query()->count())->toBe(0)
        ->and(IncidentDeletionAudit::query()->count())->toBe(2);
});

test('deleting an incident keeps dashboard counts consistent', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $incident = Incident::factory()->create(['status' => 'resolved']);

    PcrReport::create([
        'incident_id' => $incident->id,
        'date_of_incident' => now()->toDateString(),
    ]);

    $this->actingAs($admin)
        ->delete(route('incidents.destroy', [
            'current_team' => $admin->currentTeam->slug,
            'incident' => $incident->id,
        ]))
        ->assertRedirect();

    $this->actingAs($admin)
        ->get(route('incidents.index', ['current_team' => $admin->currentTeam->slug]))
        ->assertInertia(fn ($page) => $page->where('stats.total', 0));
});
