<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\IncidentStatusHistory;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LiveDispatchController extends Controller
{
    /**
     * Seconds without an acceptance before the dashboard flags an incident
     * as having no responder yet.
     */
    public const NO_RESPONDER_AFTER_SECONDS = 90;

    /**
     * Incidents filed after the id the dashboard last saw, plus every incident
     * still waiting for a responder so the alarm can be reconciled.
     */
    public function newIncidents(Request $request): JsonResponse
    {
        $latestId = (int) Incident::query()->max('id');
        $afterId = $request->filled('after_id')
            ? (int) $request->query('after_id')
            : $latestId;

        $incidents = Incident::query()
            ->with(['barangay:id,name', 'reporter:id,name,phone'])
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (Incident $incident): array => [
                'id' => $incident->id,
                'reference_no' => $incident->reference_no,
                'accident_type' => $incident->accident_type,
                'severity' => $incident->severity,
                'status' => $incident->status,
                'latitude' => (float) $incident->latitude,
                'longitude' => (float) $incident->longitude,
                'scene_location' => $incident->scene_location,
                'place' => $incident->scene_location ?: $incident->barangay?->name,
                'is_sos' => (bool) $incident->is_sos,
                'casualties_count' => $incident->casualties_count === null ? null : (int) $incident->casualties_count,
                'reported_at' => $incident->reported_at?->toIso8601String(),
                'caller_name' => $incident->reporter?->name ?? $incident->caller_name,
                'caller_phone' => $incident->reporter?->phone ?? $incident->caller_phone,
            ])
            ->values();

        return response()->json([
            'incidents' => $incidents,
            'recent_incidents' => DashboardController::recentIncidents()->values()->all(),
            'awaiting' => $this->awaitingIncidents(),
            'no_responder_after_seconds' => self::NO_RESPONDER_AFTER_SECONDS,
            'latest_id' => max($latestId, (int) $incidents->max('id')),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Incidents nobody has accepted yet: the dashboard keeps their banner and
     * alarm alive until one is taken, cancelled or resolved.
     *
     * @return array<int, array<string, mixed>>
     */
    private function awaitingIncidents(): array
    {
        return Incident::query()
            ->with('barangay:id,name')
            ->whereNull('assigned_user_id')
            ->whereIn('status', ['new', 'verified'])
            ->orderByDesc('reported_at')
            ->limit(20)
            ->get()
            ->map(function (Incident $incident): array {
                $reportedAt = Carbon::parse($incident->reported_at);
                $waiting = max(0, (int) $reportedAt->diffInSeconds(now(), false));

                return [
                    'id' => $incident->id,
                    'reference_no' => $incident->reference_no,
                    'accident_type' => $incident->accident_type,
                    'severity' => $incident->severity,
                    'status' => $incident->status,
                    'latitude' => (float) $incident->latitude,
                    'longitude' => (float) $incident->longitude,
                    'scene_location' => $incident->scene_location,
                    'place' => $incident->scene_location ?: $incident->barangay?->name,
                    'is_sos' => (bool) $incident->is_sos,
                    'casualties_count' => $incident->casualties_count === null ? null : (int) $incident->casualties_count,
                    'reported_at' => $reportedAt->toIso8601String(),
                    'seconds_waiting' => $waiting,
                    'no_responder' => $waiting >= self::NO_RESPONDER_AFTER_SECONDS,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Responder position, trail, hospital destination and timeline for every
     * incident the operations centre is following right now.
     */
    public function tracking(): JsonResponse
    {
        $active = Incident::query()
            ->with(['assignee:id,name,phone', 'barangay:id,name', 'hospital:id,name,latitude,longitude,address,phone'])
            ->whereNotNull('assigned_user_id')
            ->whereIn('status', ['dispatched', ...Incident::TRACKING_STATUSES])
            ->orderByDesc('dispatched_at')
            ->limit(20)
            ->get()
            ->map(fn (Incident $incident): array => $this->trackingPayload($incident));

        $recentlyResolved = Incident::query()
            ->with(['assignee:id,name,phone', 'hospital:id,name,latitude,longitude,address,phone'])
            ->where('status', 'resolved')
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', now()->subMinutes(30))
            ->orderByDesc('resolved_at')
            ->limit(10)
            ->get()
            ->map(fn (Incident $incident): array => $this->trackingPayload($incident));

        return response()->json([
            'active' => $active,
            'recently_resolved' => $recentlyResolved,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trackingPayload(Incident $incident): array
    {
        $responder = $incident->assignee;
        $hospital = $incident->hospital;

        $locations = $incident->responderLocations()
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get();

        $latest = $locations->last();

        $position = null;

        if ($latest) {
            $position = [
                'latitude' => $latest->latitude,
                'longitude' => $latest->longitude,
                'speed' => $latest->speed,
                'heading' => $latest->heading,
                'recorded_at' => $latest->recorded_at->toIso8601String(),
            ];
        } elseif ($responder && $responder->last_latitude !== null && $responder->last_longitude !== null) {
            $position = [
                'latitude' => $responder->last_latitude,
                'longitude' => $responder->last_longitude,
                'speed' => null,
                'heading' => null,
                'recorded_at' => $responder->last_location_at?->toIso8601String(),
            ];
        }

        $destination = $incident->status === 'transported' && $hospital && $hospital->latitude !== null
            ? [
                'latitude' => (float) $hospital->latitude,
                'longitude' => (float) $hospital->longitude,
                'label' => 'hospital',
            ]
            : [
                'latitude' => (float) $incident->latitude,
                'longitude' => (float) $incident->longitude,
                'label' => 'incident',
            ];

        $distanceKm = null;
        $etaMinutes = null;

        if ($position) {
            $distanceKm = round(Geo::distanceKm(
                $position['latitude'],
                $position['longitude'],
                $destination['latitude'],
                $destination['longitude'],
            ), 2);

            $etaMinutes = Geo::etaMinutes($distanceKm, $latest?->speed);
        }

        return [
            'id' => $incident->id,
            'reference_no' => $incident->reference_no,
            'status' => $incident->status,
            'accident_type' => $incident->accident_type,
            'scene_location' => $incident->scene_location,
            'latitude' => (float) $incident->latitude,
            'longitude' => (float) $incident->longitude,
            'is_tracking' => $incident->isTrackingActive(),
            'casualties_count' => $incident->casualties_count === null ? null : (int) $incident->casualties_count,
            'dispatched_at' => $incident->dispatched_at?->toIso8601String(),
            'resolved_at' => $incident->resolved_at?->toIso8601String(),
            'responder' => $responder
                ? [
                    'id' => $responder->id,
                    'name' => $responder->name,
                    'phone' => $responder->phone,
                    'latitude' => $position['latitude'] ?? null,
                    'longitude' => $position['longitude'] ?? null,
                    'speed' => $position['speed'] ?? null,
                    'heading' => $position['heading'] ?? null,
                    'recorded_at' => $position['recorded_at'] ?? null,
                ]
                : null,
            'trail' => $locations
                ->take(-200)
                ->map(fn ($location): array => [
                    'latitude' => $location->latitude,
                    'longitude' => $location->longitude,
                    'recorded_at' => $location->recorded_at->toIso8601String(),
                ])
                ->values(),
            'hospital' => $hospital
                ? [
                    'id' => $hospital->id,
                    'name' => $hospital->name,
                    'address' => $hospital->address,
                    'phone' => $hospital->phone,
                    'latitude' => $hospital->latitude === null ? null : (float) $hospital->latitude,
                    'longitude' => $hospital->longitude === null ? null : (float) $hospital->longitude,
                ]
                : null,
            'destination' => $destination,
            'distance_km' => $distanceKm,
            'eta_minutes' => $etaMinutes,
            'delivered_hospital' => $incident->status === 'resolved' ? $hospital?->name : null,
            'timeline' => $this->timeline($incident),
        ];
    }

    /**
     * @return array<int, array{status: string, from_status: string|null, note: string|null, changed_at: string, by: string|null}>
     */
    private function timeline(Incident $incident): array
    {
        return $incident->statusHistory()
            ->with('user:id,name')
            ->orderBy('changed_at')
            ->orderBy('id')
            ->get()
            ->map(fn (IncidentStatusHistory $entry): array => [
                'status' => $entry->to_status,
                'from_status' => $entry->from_status,
                'note' => $entry->note,
                'changed_at' => $entry->changed_at->toIso8601String(),
                'by' => $entry->user?->name,
            ])
            ->values()
            ->all();
    }
}
