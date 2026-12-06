<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncidentResource;
use App\Models\Incident;
use App\Models\ResponderLocation;
use App\Models\User;
use App\Models\UserChangeAudit;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ResponderController extends Controller
{
    /**
     * Incidents the responder can act on: their own assigned work plus the new
     * incidents broadcast to everyone on duty until one responder accepts.
     */
    public function alerts(Request $request): JsonResponse
    {
        $responder = $request->user();

        if (! $responder->on_duty || $responder->duty_status === 'off_duty') {
            return $this->alertsResponse($responder, collect());
        }

        $assigned = Incident::query()
            ->with(['assignee', 'latestResponderLocation', 'hospital', 'pcrReport'])
            ->where('assigned_user_id', $responder->id)
            ->whereNotIn('status', Incident::CLOSED_STATUSES)
            ->orderByDesc('reported_at')
            ->get()
            ->map(fn (Incident $incident): array => $this->alertPayload($incident, $responder, false));

        $available = $responder->on_duty
            ? Incident::query()
                ->with(['barangay:id,name'])
                ->whereNull('assigned_user_id')
                ->where('status', 'new')
                ->orderByDesc('reported_at')
                ->get()
                ->map(fn (Incident $incident): array => $this->alertPayload($incident, $responder, true))
            : collect();

        $alerts = $assigned
            ->concat($available)
            ->sortByDesc('reported_at')
            ->values();

        return $this->alertsResponse($responder, $alerts);
    }

    /**
     * The alert feed plus the responder's current duty state so the app can
     * update its duty banner on the same poll.
     */
    private function alertsResponse(User $responder, Collection $alerts): JsonResponse
    {
        return response()->json([
            'alerts' => $alerts->values(),
            'duty_status' => $responder->duty_status,
            'on_duty' => (bool) $responder->on_duty,
        ]);
    }

    /**
     * Set the responder's duty state from the app.
     */
    public function updateDuty(Request $request): JsonResponse
    {
        $raw = (string) $request->input('duty_status', '');
        $normalized = $this->normalizeDutyStatus($raw);
        $request->merge(['duty_status' => $normalized]);

        $validated = $request->validate([
            'duty_status' => ['required', Rule::in(['available', 'on_mission', 'off_duty'])],
        ]);

        $user = $request->user();
        $isOnDuty = $validated['duty_status'] !== 'off_duty';
        $oldStatus = $user->duty_status;

        DB::transaction(function () use ($user, $validated, $isOnDuty, $oldStatus): void {
            $user->update([
                'on_duty' => $isOnDuty,
                'duty_started_at' => $isOnDuty && ! $user->on_duty
                    ? now()
                    : ($isOnDuty ? $user->duty_started_at : null),
                'duty_status' => $validated['duty_status'],
            ]);

            if ($validated['duty_status'] !== $oldStatus) {
                UserChangeAudit::create([
                    'actor_id' => $user->id,
                    'target_id' => $user->id,
                    'action' => 'duty_changed',
                    'from_value' => $oldStatus,
                    'to_value' => $validated['duty_status'],
                    'source' => 'app',
                ]);
            }
        });

        return response()->json([
            'duty_status' => $validated['duty_status'],
            'on_duty' => (bool) $user->on_duty,
            'duty_started_at' => $user->duty_started_at?->toIso8601String(),
        ]);
    }

    /**
     * Normalize the duty status sent by the mobile app into one of the stored values.
     */
    private function normalizeDutyStatus(string $value): string
    {
        $value = trim($value);
        $value = str_replace([' ', '-', '.'], '_', $value);
        $value = preg_replace('/([a-z])([A-Z])/', '$1_$2', $value) ?? $value;
        $value = strtolower($value);
        $value = preg_replace('/_+/', '_', $value) ?? $value;

        return trim($value, '_');
    }

    /**
     * Record one position report for the incident the responder is working.
     */
    public function recordLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'incident_id' => ['required', 'integer', 'exists:incidents,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
        ]);

        $responder = $request->user();
        $incident = Incident::query()->findOrFail($validated['incident_id']);

        abort_unless(
            $incident->isAssignedTo($responder),
            403,
            __('This incident is not assigned to you.'),
        );

        if (! $incident->isTrackingActive()) {
            return response()->json([
                'message' => __('Tracking has ended for this incident.'),
            ], 422);
        }

        $recordedAt = now();

        $location = ResponderLocation::query()->create([
            'incident_id' => $incident->id,
            'user_id' => $responder->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'speed' => $validated['speed'] ?? null,
            'heading' => $validated['heading'] ?? null,
            'recorded_at' => $recordedAt,
        ]);

        $responder->update([
            'last_latitude' => $validated['latitude'],
            'last_longitude' => $validated['longitude'],
            'last_location_at' => $recordedAt,
        ]);

        return response()->json([
            'incident_id' => $incident->id,
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
            'speed' => $location->speed,
            'heading' => $location->heading,
            'recorded_at' => $location->recorded_at->toIso8601String(),
        ], 201);
    }

    /**
     * One alert row: the incident payload plus the responder's distance to it.
     *
     * @return array<string, mixed>
     */
    private function alertPayload(Incident $incident, User $responder, bool $isAvailable): array
    {
        $payload = (new IncidentResource($incident, limited: $isAvailable))->resolve();
        $payload['is_available'] = $isAvailable;
        $payload['distance_km'] = null;
        $payload['eta_minutes'] = null;

        if ($responder->last_latitude !== null && $responder->last_longitude !== null) {
            $distance = Geo::distanceKm(
                (float) $responder->last_latitude,
                (float) $responder->last_longitude,
                (float) $incident->latitude,
                (float) $incident->longitude,
            );

            $payload['distance_km'] = round($distance, 2);
            $payload['eta_minutes'] = Geo::etaMinutes($distance);
        }

        return $payload;
    }
}
