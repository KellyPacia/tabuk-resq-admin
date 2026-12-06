<?php

namespace App\Http\Resources;

use App\Models\Incident;
use App\Models\IncidentPhoto;
use App\Support\ApiValues;
use App\Support\SuggestedEquipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Incident
 */
class IncidentResource extends JsonResource
{
    /**
     * @param  bool  $limited  Strip the reporter's private details, used for the
     *                         broadcast responders see before one of them accepts.
     */
    public function __construct($resource, private readonly bool $limited = false)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->limited) {
            return $this->limitedArray();
        }

        $incident = $this->resource;
        $canSeeDetails = $this->canSeeDetails($request);

        return [
            'id' => $incident->id,
            'reference_no' => $incident->reference_no,
            'accident_type' => ApiValues::accidentType($incident->accident_type),
            'severity' => ApiValues::severity($incident->severity),
            'status' => ApiValues::status($incident->status),
            'latitude' => (float) $incident->latitude,
            'longitude' => (float) $incident->longitude,
            'location_accuracy' => $incident->location_accuracy === null ? null : (float) $incident->location_accuracy,
            'reports_count' => (int) ($incident->reports_count ?? 1),
            'scene_location' => $canSeeDetails
                ? $incident->scene_location
                : $this->approximateLocation($incident),
            'caller_name' => $canSeeDetails ? $incident->caller_name : null,
            'caller_phone' => $canSeeDetails ? $incident->caller_phone : null,
            'description' => $canSeeDetails ? $incident->cause_of_incident : null,
            'voice_transcript' => $canSeeDetails ? $incident->voice_transcript : null,
            'photo_url' => $canSeeDetails && $incident->photo_path !== null
                ? $request->root().route('api.incidents.photo', ['incident' => $incident->id], false)
                : null,
            'voice_url' => $canSeeDetails && $incident->voice_audio_path !== null
                ? $request->root().route('api.incidents.voice', ['incident' => $incident->id], false)
                : null,
            'suggested_equipment' => SuggestedEquipment::for($incident->accident_type, $incident->severity),
            'is_sos' => (bool) $incident->is_sos,
            'patients_count' => $incident->patients_count === null ? null : (int) $incident->patients_count,
            'casualties_count' => $incident->casualties_count === null ? null : (int) $incident->casualties_count,
            'reported_at' => Carbon::parse($incident->reported_at)->toIso8601String(),
            'responder' => $this->responderPayload(),
            'hospital' => $this->hospitalPayload($request),
            'disposition' => $this->disposition(),
            'has_pcr' => $incident->pcrReport()->exists(),
            'documentation_photos' => $this->when($this->canSeeDocumentationPhotos($request), fn () => $this->documentationPhotosPayload($request)),
        ];
    }

    /**
     * The broadcast payload: enough to decide whether to accept, nothing that
     * identifies the caller.
     *
     * @return array<string, mixed>
     */
    private function limitedArray(): array
    {
        $incident = $this->resource;

        return [
            'id' => $incident->id,
            'reference_no' => $incident->reference_no,
            'accident_type' => ApiValues::accidentType($incident->accident_type),
            'severity' => ApiValues::severity($incident->severity),
            'status' => ApiValues::status($incident->status),
            'approximate_location' => $this->approximateLocation($incident),
            'latitude' => round((float) $incident->latitude, 2),
            'longitude' => round((float) $incident->longitude, 2),
            'is_sos' => (bool) $incident->is_sos,
            'reported_at' => Carbon::parse($incident->reported_at)->toIso8601String(),
        ];
    }

    /**
     * The reporter, the accepted responder and the operations centre see the
     * full report; everyone else only gets the summary above.
     */
    private function canSeeDetails(Request $request): bool
    {
        $user = $request->user();
        $incident = $this->resource;

        if ($user === null) {
            return false;
        }

        return $user->role === 'admin'
            || $incident->reporter_id === $user->id
            || $incident->assigned_user_id === $user->id;
    }

    /**
     * The barangay is as precise as an unauthorised responder is allowed to be.
     */
    private function approximateLocation(Incident $incident): ?string
    {
        return $incident->barangay?->name ?? 'Tabuk City';
    }

    /**
     * The accepted responder and the last position they reported.
     *
     * @return array<string, mixed>|null
     */
    private function responderPayload(): ?array
    {
        $responder = $this->assignee;

        if ($responder === null) {
            return null;
        }

        $location = $this->latestResponderLocation;

        return [
            'id' => $responder->id,
            'name' => $responder->name,
            'phone' => $responder->phone,
            'status' => ApiValues::status($this->status),
            'latitude' => $location?->latitude,
            'longitude' => $location?->longitude,
            'heading' => $location?->heading,
            'speed' => $location?->speed,
            'location_updated_at' => $location?->recorded_at?->toIso8601String(),
        ];
    }

    /**
     * The receiving hospital, shown to the reporter as soon as one is chosen.
     * Citizens only get the name and address; staff also get contact details.
     *
     * @return array<string, mixed>|null
     */
    private function hospitalPayload(Request $request): ?array
    {
        $hospital = $this->hospital;

        if ($hospital === null) {
            return null;
        }

        $payload = [
            'id' => $hospital->id,
            'name' => $hospital->name,
            'address' => $hospital->address,
        ];

        $user = $request->user();
        $isCitizen = $user === null
            || ($user->role === 'citizen' && ! $this->resource->isAssignedTo($user));

        if ($isCitizen) {
            return $payload;
        }

        return $payload + [
            'phone' => $hospital->phone,
            'latitude' => $hospital->latitude,
            'longitude' => $hospital->longitude,
            'is_verified' => (bool) $hospital->is_verified,
        ];
    }

    /**
     * Plain-language result the tracking screen shows the reporter.
     */
    private function disposition(): ?string
    {
        $hospital = $this->hospital;

        return $hospital === null ? null : 'Patient taken to '.$hospital->name;
    }

    private function canSeeDocumentationPhotos(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && in_array($user->role, ['admin', 'responder'], true);
    }

    /**
     * Scene documentation photos, visible to responders and admins only.
     *
     * @return list<array<string, mixed>>
     */
    private function documentationPhotosPayload(Request $request): array
    {
        $user = $request->user();

        if ($user === null || ! in_array($user->role, ['admin', 'responder'], true)) {
            return [];
        }

        $incident = $this->resource;

        return $incident->documentationPhotos
            ->map(fn (IncidentPhoto $photo): array => [
                'id' => $photo->id,
                'url' => rtrim($request->root(), '/').Storage::disk('public')->url($photo->path),
                'caption' => $photo->caption,
                'taken_at' => $photo->taken_at?->toIso8601String(),
                'uploaded_by' => $photo->uploader?->name,
                'created_at' => $photo->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
