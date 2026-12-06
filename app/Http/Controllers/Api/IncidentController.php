<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncidentResource;
use App\Models\Barangay;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\IncidentPhoto;
use App\Models\IncidentReporter;
use App\Models\ResponderTeam;
use App\Models\User;
use App\Models\UserChangeAudit;
use App\Support\ApiValues;
use App\Support\IncidentMedia;
use App\Support\Push\DutyNotifier;
use App\Support\Push\IncidentNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncidentController extends Controller
{
    /**
     * Statuses a responder may set from the field.
     *
     * @var array<string, string>
     */
    private const STATUS_TIME_FIELDS = [
        'en_route' => 'time_en_route_scene',
        'on_scene' => 'time_arrived_scene',
        'transported' => 'time_en_route_hospital',
        'resolved' => 'time_arrived_hospital',
    ];

    /**
     * File an incident report from the mobile app.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'location_accuracy' => ['nullable', 'numeric', 'min:0'],
            'is_sos' => ['nullable', 'boolean'],
            'accident_type' => ['required', Rule::in(ApiValues::ACCIDENT_TYPES)],
            'severity' => ['required', Rule::in(ApiValues::SEVERITIES)],
            'story' => ['nullable', 'string', 'max:2000'],
            'voice_transcript' => ['nullable', 'string', 'max:5000'],
            'casualties_count' => ['nullable', 'integer', 'min:0', 'max:99'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'voice' => [
                'nullable',
                'file',
                // Chrome on Android reports m4a recordings as video/mp4.
                'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/aac,audio/x-aac,audio/wav,audio/x-wav,audio/wave,video/mp4',
                'max:10240',
            ],
        ]);

        $latitude = (float) $validated['latitude'];
        $longitude = (float) $validated['longitude'];
        $locationAccuracy = isset($validated['location_accuracy']) ? (float) $validated['location_accuracy'] : null;
        $barangay = $this->nearestBarangay($latitude, $longitude);
        $user = $request->user();

        $activeStatuses = ['new', 'verified', 'dispatched', 'en_route', 'on_scene'];
        $windowHours = (int) config('incidents.duplicate_window_hours', 3);
        $radius = (int) config('incidents.duplicate_radius_meters', 150);

        $candidates = Incident::query()
            ->whereIn('status', $activeStatuses)
            ->where('reported_at', '>=', now()->subHours($windowHours))
            ->get();

        $duplicate = $candidates->firstWhere('reporter_id', $user->id);

        if ($duplicate === null) {
            foreach ($candidates as $candidate) {
                $distance = $this->haversineMeters(
                    $latitude,
                    $longitude,
                    (float) $candidate->latitude,
                    (float) $candidate->longitude,
                );

                if ($distance <= $radius) {
                    $duplicate = $candidate;
                    break;
                }
            }
        }

        if ($duplicate !== null) {
            $duplicate->increment('reports_count');

            $reportedCasualties = $validated['casualties_count'] ?? null;

            if ($reportedCasualties !== null
                && ($duplicate->casualties_count === null || $reportedCasualties > $duplicate->casualties_count)) {
                $duplicate->update(['casualties_count' => (int) $reportedCasualties]);
            }

            IncidentReporter::create([
                'incident_id' => $duplicate->id,
                'user_id' => $user->id,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'location_accuracy' => $locationAccuracy,
                'reported_at' => now(),
            ]);

            $duplicate->load(['assignee', 'team']);

            $status = $duplicate->status;
            $message = match (true) {
                in_array($status, ['new', 'verified'], true) => 'Your report was already received. We are assigning a responder.',
                in_array($status, ['dispatched', 'en_route'], true) => 'A responder team is already on the way to your area.',
                $status === 'on_scene' => 'Responders are already at the scene.',
                default => 'Your report was already received.',
            };

            $responderName = $duplicate->assignee?->name ?? $duplicate->team?->name;

            $payload = array_merge(
                (new IncidentResource($duplicate))->resolve(),
                [
                    'duplicate' => true,
                    'message' => $message,
                    'responder_status' => $status,
                    'responder_name' => $responderName,
                    'eta' => null,
                ],
            );

            return response()->json($payload, 200);
        }

        $incident = Incident::create([
            'reference_no' => Incident::nextReferenceNo(),
            'reporter_id' => $user->id,
            'caller_name' => $user->name,
            'caller_phone' => $user->phone,
            'source' => 'mobile_app',
            'concern' => 'Road accident',
            'incident_category' => 'road_accident',
            'accident_type' => $validated['accident_type'],
            'severity' => $validated['severity'],
            'cause_of_incident' => $validated['story'] ?? null,
            'is_sos' => $request->boolean('is_sos'),
            'status' => 'new',
            'scene_location' => $barangay?->name,
            'barangay_id' => $barangay?->id,
            'team_id' => ResponderTeam::query()->orderBy('id')->value('id'),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_accuracy' => $locationAccuracy,
            'reports_count' => 1,
            'photo_path' => $request->file('photo')?->store('incident-photos', 'local'),
            'voice_audio_path' => $request->file('voice')?->store('incident-voice', 'local'),
            'voice_transcript' => $validated['voice_transcript'] ?? null,
            'casualties_count' => $validated['casualties_count'] ?? null,
            'reported_at' => now(),
        ]);

        IncidentReporter::create([
            'incident_id' => $incident->id,
            'user_id' => $user->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_accuracy' => $locationAccuracy,
            'reported_at' => now(),
        ]);

        $incident->recordStatusChange(null, 'new', $user->id, 'Filed from the mobile app.');

        IncidentNotifier::newIncident($incident);

        return response()->json(
            array_merge((new IncidentResource($incident))->resolve(), ['duplicate' => false]),
            201,
        );
    }

    /**
     * List the incidents the signed-in citizen filed, newest first, so the app
     * can poll them for the accepted responder's live position. Admins see all.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $incidents = Incident::query()
            ->with(['assignee', 'latestResponderLocation', 'hospital', 'pcrReport', 'documentationPhotos.uploader'])
            ->unless($user->role === 'admin', fn ($query) => $query->where('reporter_id', $user->id))
            ->orderByDesc('reported_at')
            ->get();

        return response()->json(
            IncidentResource::collection($incidents)->resolve(),
        );
    }

    /**
     * Show one incident to the citizen who filed it or the responder it is assigned to.
     */
    public function show(Request $request, Incident $incident): JsonResponse
    {
        $this->authorizeView($request->user(), $incident);

        $incident->load(['assignee', 'latestResponderLocation', 'hospital', 'pcrReport', 'documentationPhotos.uploader']);

        return response()->json(
            (new IncidentResource($incident))->resolve(),
        );
    }

    /**
     * Stream the photo the reporter attached, to the people allowed to see it.
     */
    public function photo(Request $request, Incident $incident): StreamedResponse
    {
        $this->authorizeView($request->user(), $incident);

        return IncidentMedia::response($incident, 'photo_path');
    }

    /**
     * Stream the voice recording the reporter attached, to the same people.
     */
    public function voice(Request $request, Incident $incident): StreamedResponse
    {
        $this->authorizeView($request->user(), $incident);

        return IncidentMedia::response($incident, 'voice_audio_path');
    }

    /**
     * First approved responder to ask for an unassigned incident gets it.
     */
    public function accept(Request $request, Incident $incident): JsonResponse
    {
        $responder = $request->user();

        $accepted = DB::transaction(function () use ($incident, $responder): ?Incident {
            $locked = Incident::query()->lockForUpdate()->find($incident->id);

            if (! $locked
                || $locked->assigned_user_id !== null
                || ! in_array($locked->status, ['new', 'verified'], true)) {
                return null;
            }

            $fromStatus = $locked->status;

            $locked->update([
                'assigned_user_id' => $responder->id,
                'status' => 'dispatched',
                'dispatched_at' => now(),
                'accepted_at' => now(),
            ]);

            $locked->recordStatusChange($fromStatus, 'dispatched', $responder->id, 'Accepted from the mobile app.');

            if ($responder->duty_status !== 'on_mission') {
                UserChangeAudit::create([
                    'actor_id' => $responder->id,
                    'target_id' => $responder->id,
                    'action' => 'duty_changed',
                    'from_value' => $responder->duty_status,
                    'to_value' => 'on_mission',
                    'source' => 'incident',
                ]);
            }

            $responder->update([
                'on_duty' => true,
                'duty_status' => 'on_mission',
            ]);

            return $locked->refresh();
        });

        if (! $accepted) {
            return response()->json([
                'message' => __('This incident was already accepted.'),
            ], 409);
        }

        IncidentNotifier::responderAccepted($accepted, $responder);
        IncidentNotifier::incidentTaken($accepted, $responder);

        return response()->json(
            (new IncidentResource($accepted))->resolve(),
        );
    }

    /**
     * Advance an assigned incident and record the field time on its PCR.
     */
    public function updateStatus(Request $request, Incident $incident): JsonResponse
    {
        abort_unless($incident->isAssignedTo($request->user()), 403, __('This incident is not assigned to you.'));

        if ($incident->isClosed()) {
            return response()->json([
                'message' => __('This incident is already closed.'),
            ], 422);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(ApiValues::FIELD_STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
            'hospital_id' => [
                'nullable',
                'integer',
                Rule::exists('hospitals', 'id')->where('is_active', true),
            ],
        ]);

        $status = $validated['status'];
        $now = now();

        $hospitalId = $incident->hospital_id;

        if ($status === 'transported') {
            $hospital = $this->transportDestination($validated['hospital_id'] ?? null, $incident);

            if ($hospital === null) {
                return response()->json([
                    'message' => __('No active hospital is on record.'),
                    'errors' => [
                        'hospital_id' => [__('Verify an active hospital in the dashboard or choose one explicitly.')],
                    ],
                ], 422);
            }

            $hospitalId = $hospital->id;
        } elseif ($status === 'resolved' && array_key_exists('hospital_id', $validated) && $validated['hospital_id'] !== null) {
            $hospital = Hospital::query()->active()->find($validated['hospital_id']);

            if ($hospital === null) {
                return response()->json([
                    'message' => __('No active hospital is on record.'),
                    'errors' => [
                        'hospital_id' => [__('Verify an active hospital in the dashboard or choose one explicitly.')],
                    ],
                ], 422);
            }

            $hospitalId = $hospital->id;
        }

        $report = $incident->pcrReport()->firstOrCreate([], [
            'status' => 'draft',
            'date_of_incident' => $incident->reported_at?->toDateString() ?? $now->toDateString(),
            'time_of_call' => $incident->reported_at?->format('H:i:s'),
            'caller_name' => $incident->caller_name,
            'concern' => $incident->concern,
            'scene_location' => $incident->scene_location,
            'team_id' => $incident->team_id,
            'ambulance_id' => $incident->ambulance_id,
        ]);

        $report->update([
            self::STATUS_TIME_FIELDS[$status] => $now->format('H:i:s'),
            'status_note' => $validated['note'] ?? $report->status_note,
        ]);

        $fromStatus = $incident->status;

        $incident->update([
            'status' => $status,
            'hospital_id' => $hospitalId,
            'resolved_at' => $status === 'resolved' ? $now : $incident->resolved_at,
        ]);

        if ($incident->assignee) {
            $assignee = $incident->assignee;
            $oldStatus = $assignee->duty_status;
            $dutyChanged = false;
            $newDutyStatus = $oldStatus;

            if (in_array($status, ['dispatched', 'en_route', 'on_scene'], true)) {
                $dutyChanged = $assignee->duty_status !== 'on_mission' || ! $assignee->on_duty;
                $newDutyStatus = 'on_mission';

                if ($assignee->duty_status !== 'on_mission') {
                    UserChangeAudit::create([
                        'actor_id' => $request->user()->id,
                        'target_id' => $assignee->id,
                        'action' => 'duty_changed',
                        'from_value' => $oldStatus,
                        'to_value' => 'on_mission',
                        'source' => 'incident',
                    ]);
                }

                $assignee->update([
                    'on_duty' => true,
                    'duty_status' => 'on_mission',
                ]);
            } elseif (in_array($status, ['resolved', 'cancelled'], true)) {
                // Only auto-switch back when the responder was on a mission;
                // never override a manually chosen off_duty state.
                if ($assignee->duty_status === 'on_mission') {
                    $dutyChanged = true;
                    $newDutyStatus = 'available';

                    UserChangeAudit::create([
                        'actor_id' => $request->user()->id,
                        'target_id' => $assignee->id,
                        'action' => 'duty_changed',
                        'from_value' => $oldStatus,
                        'to_value' => 'available',
                        'source' => 'incident',
                    ]);

                    $assignee->update([
                        'on_duty' => true,
                        'duty_status' => 'available',
                    ]);
                }
            }

            if ($dutyChanged) {
                DutyNotifier::changed($assignee, $newDutyStatus);
            }
        }

        $incident->recordStatusChange($fromStatus, $status, $request->user()->id, $validated['note'] ?? null);

        IncidentNotifier::statusChanged($incident, $status);

        return response()->json(
            (new IncidentResource($incident->refresh()))->resolve(),
        );
    }

    /**
     * Set or change the receiving hospital before the case is completed.
     */
    public function updateHospital(Request $request, Incident $incident): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->role === 'admin' || $incident->isAssignedTo($user),
            403,
            __('This incident is not assigned to you.'),
        );

        $validated = $request->validate([
            'hospital_id' => [
                'required',
                'integer',
                Rule::exists('hospitals', 'id')->where('is_active', true),
            ],
        ]);

        $hospital = Hospital::query()->active()->find($validated['hospital_id']);

        if ($hospital === null) {
            return response()->json([
                'message' => __('No active hospital is on record.'),
                'errors' => [
                    'hospital_id' => [__('Verify an active hospital in the dashboard or choose one explicitly.')],
                ],
            ], 422);
        }

        $incident->update(['hospital_id' => $hospital->id]);

        $incident->recordStatusChange(
            $incident->status,
            $incident->status,
            $user->id,
            __('Receiving hospital set to :hospital.', ['hospital' => $hospital->name]),
        );

        IncidentNotifier::hospitalAssigned($incident->refresh(), $hospital);

        return response()->json(
            (new IncidentResource($incident->refresh()))->resolve(),
        );
    }

    /**
     * Correct the number of casualties once the responder is on scene.
     */
    public function updateCasualties(Request $request, Incident $incident): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->role === 'admin' || $incident->isAssignedTo($user),
            403,
            __('This incident is not assigned to you.'),
        );

        $validated = $request->validate([
            'casualties_count' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $incident->update(['casualties_count' => (int) $validated['casualties_count']]);

        $incident->recordStatusChange(
            $incident->status,
            $incident->status,
            $user->id,
            'Casualties updated: '.$validated['casualties_count'],
        );

        return response()->json(
            (new IncidentResource($incident->refresh()))->resolve(),
        );
    }

    private function authorizeView(User $user, Incident $incident): void
    {
        if ($user->role === 'admin') {
            return;
        }

        if ($user->role === 'citizen' && $incident->reporter_id === $user->id) {
            return;
        }

        if (in_array($user->role, User::RESPONDER_ROLES, true) && $incident->isAssignedTo($user)) {
            return;
        }

        abort(403, __('You may not view this incident.'));
    }

    /**
     * The hospital the responder picked, otherwise the nearest active one to
     * the ambulance (or the scene before the first position report).
     */
    private function transportDestination(?int $hospitalId, Incident $incident): ?Hospital
    {
        if ($hospitalId !== null) {
            return Hospital::query()->active()->find($hospitalId);
        }

        $location = $incident->responderLocations()
            ->orderByDesc('recorded_at')
            ->first(['latitude', 'longitude']);

        return Hospital::nearestTo(
            (float) ($location?->latitude ?? $incident->latitude),
            (float) ($location?->longitude ?? $incident->longitude),
            1,
        )->first();
    }

    /**
     * Great-circle distance between two coordinates, in meters.
     */
    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;

        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLon = deg2rad($lon2 - $lon1);

        $a = sin($deltaLat / 2) ** 2
            + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLon / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Closest barangay to the reported pin, used for the dashboard location label.
     */
    private function nearestBarangay(float $latitude, float $longitude): ?Barangay
    {
        $nearest = Barangay::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(function (Barangay $barangay) use ($latitude, $longitude): array {
                $latitudeDelta = (float) $barangay->latitude - $latitude;
                $longitudeDelta = (float) $barangay->longitude - $longitude;

                return [
                    'barangay' => $barangay,
                    'distance' => sqrt($latitudeDelta ** 2 + $longitudeDelta ** 2),
                ];
            })
            ->sortBy('distance')
            ->first(fn (array $candidate): bool => $candidate['distance'] <= 0.12);

        return $nearest['barangay'] ?? null;
    }

    /**
     * List scene documentation photos for an incident.
     */
    public function photos(Request $request, Incident $incident): JsonResponse
    {
        $this->authorizeView($request->user(), $incident);

        $photos = $incident->documentationPhotos()->with('uploader:id,name')->get();

        return response()->json([
            'photos' => $photos->map(fn (IncidentPhoto $photo): array => $this->photoPayload($request, $photo))->values(),
        ]);
    }

    /**
     * Upload a scene documentation photo.
     */
    public function storePhoto(Request $request, Incident $incident): JsonResponse
    {
        $user = $request->user();

        if (! ($user->role === 'admin' || ($user->role === 'responder' && $incident->isAssignedTo($user)))) {
            abort(403, __('You may not upload photos for this incident.'));
        }

        $allowedStatuses = ['dispatched', 'en_route', 'on_scene', 'transported'];
        $resolvedRecently = $incident->status === 'resolved'
            && $incident->resolved_at !== null
            && $incident->resolved_at->greaterThanOrEqualTo(now()->subHours(2));

        if (! in_array($incident->status, $allowedStatuses, true) && ! $resolvedRecently) {
            return response()->json([
                'message' => __('Photos can only be added while the incident is active or within 2 hours of resolution.'),
            ], 422);
        }

        if ($incident->documentationPhotos()->count() >= 15) {
            return response()->json([
                'message' => __('This incident already has the maximum of 15 documentation photos.'),
            ], 422);
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $cacheKey = 'incident_photo_idempotency:'.$user->id.':'.$idempotencyKey;
            $cachedId = cache()->get($cacheKey);
            if ($cachedId !== null) {
                $cached = IncidentPhoto::query()->find($cachedId);
                if ($cached !== null) {
                    return response()->json($this->photoPayload($request, $cached), 200);
                }
            }
        }

        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'caption' => ['nullable', 'string', 'max:255'],
            'taken_at' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $file = $request->file('photo');
        $path = $file->store('incidents/'.$incident->id.'/documentation', 'public');

        $photo = IncidentPhoto::create([
            'incident_id' => $incident->id,
            'user_id' => $user->id,
            'path' => $path,
            'caption' => $validated['caption'] ?? null,
            'taken_at' => isset($validated['taken_at']) ? Carbon::parse($validated['taken_at']) : null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
        ]);

        $photo->load('uploader:id,name');

        $incident->recordStatusChange($incident->status, $incident->status, $user->id, __('Responder added a scene documentation photo.'));

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            cache()->put('incident_photo_idempotency:'.$user->id.':'.$idempotencyKey, $photo->id, now()->addHours(24));
        }

        return response()->json($this->photoPayload($request, $photo), 201);
    }

    /**
     * Delete a scene documentation photo.
     */
    public function destroyPhoto(Request $request, Incident $incident, IncidentPhoto $photo): JsonResponse
    {
        $user = $request->user();

        if ($photo->incident_id !== $incident->id) {
            abort(404);
        }

        if (! ($user->role === 'admin' || $photo->user_id === $user->id)) {
            abort(403, __('You may not delete this photo.'));
        }

        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        return response()->json(['message' => __('Photo deleted.')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function photoPayload(Request $request, IncidentPhoto $photo): array
    {
        return [
            'id' => $photo->id,
            'url' => rtrim($request->root(), '/').Storage::disk('public')->url($photo->path),
            'caption' => $photo->caption,
            'taken_at' => $photo->taken_at?->toIso8601String(),
            'uploaded_by' => $photo->uploader?->name,
            'created_at' => $photo->created_at?->toIso8601String(),
        ];
    }
}
