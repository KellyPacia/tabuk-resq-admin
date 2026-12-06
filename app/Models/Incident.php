<?php

namespace App\Models;

use Database\Factories\IncidentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property-read Barangay|null $barangay
 * @property-read Hospital|null $hospital
 * @property-read User|null $assignee
 * @property-read User|null $reporter
 * @property-read ResponderLocation|null $latestResponderLocation
 */
class Incident extends Model
{
    /** @use HasFactory<IncidentFactory> */
    use HasFactory;

    /**
     * Statuses during which the responder location is tracked, including the accepted (dispatched) phase before the responder marks en route.
     *
     * @var list<string>
     */
    public const TRACKING_STATUSES = ['dispatched', 'en_route', 'on_scene', 'transported'];

    /**
     * Statuses that close an incident and end live tracking.
     *
     * @var list<string>
     */
    public const CLOSED_STATUSES = ['resolved', 'cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_sos' => 'boolean',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'accepted_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_accuracy' => 'decimal:2',
            'reports_count' => 'integer',
            'casualties_count' => 'integer',
        ];
    }

    /**
     * The casualty figure to report: the responder-corrected count when set,
     * otherwise the count given with the report, otherwise the PCR patients.
     */
    public function effectiveCasualtyCount(): int
    {
        if ($this->casualties_count !== null) {
            return (int) $this->casualties_count;
        }

        if ($this->patients_count !== null) {
            return (int) $this->patients_count;
        }

        return (int) $this->pcrReport?->patients()->count();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<ResponderTeam, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(ResponderTeam::class, 'team_id');
    }

    /**
     * The responder on duty that the incident was dispatched to.
     */
    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return BelongsTo<Ambulance, $this>
     */
    public function ambulance(): BelongsTo
    {
        return $this->belongsTo(Ambulance::class);
    }

    /**
     * The hospital the patient is being transported to, if any.
     */
    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class, 'hospital_id');
    }

    /**
     * Every status change recorded for this incident.
     */
    /**
     * @return HasMany<IncidentStatusHistory, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(IncidentStatusHistory::class);
    }

    /**
     * Position reports sent by the assigned responder.
     */
    /**
     * @return HasMany<ResponderLocation, $this>
     */
    public function responderLocations(): HasMany
    {
        return $this->hasMany(ResponderLocation::class);
    }

    /**
     * Citizens who reported this incident (including the original reporter).
     */
    /**
     * @return HasMany<IncidentReporter, $this>
     */
    public function reporters(): HasMany
    {
        return $this->hasMany(IncidentReporter::class);
    }

    /**
     * The last position the assigned responder sent, shown to the citizen.
     */
    /**
     * @return HasOne<ResponderLocation, $this>
     */
    public function latestResponderLocation(): HasOne
    {
        return $this->hasOne(ResponderLocation::class)->ofMany('recorded_at', 'max');
    }

    /**
     * Whether the responder is still being tracked for this incident.
     */
    public function isTrackingActive(): bool
    {
        return in_array($this->status, self::TRACKING_STATUSES, true);
    }

    /**
     * Append one entry to the incident's status history.
     */
    public function recordStatusChange(?string $fromStatus, string $toStatus, ?int $userId = null, ?string $note = null): IncidentStatusHistory
    {
        return $this->statusHistory()->create([
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'user_id' => $userId,
            'note' => $note,
            'changed_at' => now(),
        ]);
    }

    /**
     * Responder-uploaded scene documentation photos.
     *
     * @return HasMany<IncidentPhoto, $this>
     */
    public function documentationPhotos(): HasMany
    {
        return $this->hasMany(IncidentPhoto::class)->orderBy('created_at');
    }

    /**
     * @return HasOne<PcrReport, $this>
     */
    public function pcrReport(): HasOne
    {
        return $this->hasOne(PcrReport::class);
    }

    /**
     * Whether the responder on duty has this incident assigned to them.
     */
    public function isAssignedTo(User $user): bool
    {
        return $this->assigned_user_id !== null && $this->assigned_user_id === $user->id;
    }

    /**
     * Whether the incident is still open for the operations centre.
     */
    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    /**
     * Build the next reference number for the current year, e.g. RQ-2026-0011.
     */
    public static function nextReferenceNo(): string
    {
        $prefix = 'RQ-'.now()->format('Y').'-';
        $last = static::query()
            ->where('reference_no', 'like', $prefix.'%')
            ->orderByDesc('reference_no')
            ->value('reference_no');

        $sequence = $last ? (int) Str::afterLast($last, '-') + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
