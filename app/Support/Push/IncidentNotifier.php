<?php

namespace App\Support\Push;

use App\Jobs\RepeatIncidentAlert;
use App\Models\DeviceToken;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Builds the push notifications the incident workflow sends: a persistent
 * alarm to on-duty responders for a new report, the "taken" cancellation, and
 * progress updates to the reporter.
 */
final class IncidentNotifier
{
    /**
     * Android channel the mobile app registers for incident progress updates.
     */
    private const CHANNEL = 'incident_alerts';

    /**
     * Android channel the mobile app rings for new-incident alarms.
     */
    public const ALARM_CHANNEL = 'incident_alarm';

    /**
     * How many times an unanswered alarm is re-sent after the first alert.
     */
    public const REPEAT_LIMIT = 10;

    /**
     * Seconds between alarm repeats.
     */
    public const REPEAT_INTERVAL_SECONDS = 30;

    /**
     * Seconds without an acceptance before the alarm escalates.
     */
    public const ESCALATION_AFTER_SECONDS = 120;

    /**
     * Seconds between escalated alarm repeats.
     */
    public const ESCALATION_INTERVAL_SECONDS = 120;

    /**
     * How long the alarm data stays valid, counted from the report time.
     */
    private const ALERT_TTL_MINUTES = 10;

    /**
     * @var array<string, string>
     */
    private const ACCIDENT_TYPE_LABELS = [
        'motorcycle_collision' => 'Motorcycle collision',
        'vehicle_collision' => 'Vehicle collision',
        'pedestrian_hit' => 'Pedestrian hit',
        'hit_and_run' => 'Hit and run',
        'other' => 'Other accident',
    ];

    /**
     * @var array<string, string>
     */
    private const SEVERITY_LABELS = [
        'minor' => 'Minor',
        'serious' => 'Serious',
        'life_threatening' => 'Life threatening',
    ];

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const STATUS_UPDATES = [
        'en_route' => ['Help is on the way', 'A responder is en route to your location.'],
        'on_scene' => ['Responder on scene', 'Emergency responders have arrived at the scene.'],
        'transported' => ['On the way to hospital', 'You are being transported to :hospital.'],
        'resolved' => ['Incident resolved', 'Your report has been resolved. Thank you.'],
    ];

    /**
     * Ring every approved responder who is on duty, then keep repeating the
     * alarm until one of them accepts or the incident leaves the queue.
     */
    public static function newIncident(Incident $incident): void
    {
        $incident->loadMissing('barangay:id,name');

        /** @var list<string> $tokens */
        $tokens = self::responderTokens();

        if ($tokens === []) {
            return;
        }

        PushDispatcher::send(
            $tokens,
            'New road accident',
            self::summary($incident),
            self::alertData($incident, 'new_incident', 0),
            self::ALARM_CHANNEL,
            'high',
            dataOnly: true,
        );

        self::scheduleRepeat($incident);
    }

    /**
     * Stop the alarm on every other phone as soon as one responder accepts.
     */
    public static function incidentTaken(Incident $incident, User $accepter): void
    {
        /** @var list<string> $tokens */
        $tokens = self::responderTokens($accepter->id);

        PushDispatcher::send(
            $tokens,
            'Incident taken',
            'Another responder accepted this incident.',
            [
                'incident_id' => (string) $incident->id,
                'type' => 'incident_taken',
            ],
            self::ALARM_CHANNEL,
            'high',
            dataOnly: true,
        );
    }

    /**
     * Re-send the alarm with a rising repeat counter. Once an incident has
     * waited at least two minutes without an acceptance the message escalates
     * to a stronger "NO RESPONDER YET" alarm.
     */
    public static function repeatAlert(Incident $incident, int $repeat, bool $escalated = false): void
    {
        $incident->loadMissing('barangay:id,name');

        /** @var list<string> $tokens */
        $tokens = self::responderTokens();

        if ($escalated) {
            $title = 'NO RESPONDER YET';
            $body = 'NO RESPONDER YET: '.self::summary($incident);
        } else {
            $title = 'New road accident';
            $body = self::summary($incident);
        }

        PushDispatcher::send(
            $tokens,
            $title,
            $body,
            self::alertData($incident, 'new_incident', $repeat),
            self::ALARM_CHANNEL,
            'high',
            dataOnly: true,
        );
    }

    /**
     * Queue the first repeat. Without a worker there is nothing to delay, so
     * the alarm stays a single alert.
     */
    private static function scheduleRepeat(Incident $incident): void
    {
        if (PushDispatcher::shouldRunInline()) {
            return;
        }

        dispatch(new RepeatIncidentAlert($incident->id))
            ->delay(now()->addSeconds(self::REPEAT_INTERVAL_SECONDS))
            ->afterCommit();
    }

    /**
     * Devices of the approved responders on duty right now.
     *
     * @return list<string>
     */
    private static function responderTokens(?int $exceptUserId = null): array
    {
        /** @var list<string> $tokens */
        $tokens = DeviceToken::query()
            ->whereIn('user_id', User::query()
                ->select('id')
                ->whereIn('role', User::RESPONDER_ROLES)
                ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
                ->where('is_active', true)
                ->where('on_duty', true)
                ->where('duty_status', '!=', 'off_duty')
                ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId)))
            ->pluck('token')
            ->all();

        return $tokens;
    }

    /**
     * The alarm payload the mobile app needs to ring and to stop ringing.
     *
     * @return array<string, string>
     */
    private static function alertData(Incident $incident, string $type, int $repeat): array
    {
        return [
            'incident_id' => (string) $incident->id,
            'type' => $type,
            'severity' => (string) $incident->severity,
            'latitude' => (string) $incident->latitude,
            'longitude' => (string) $incident->longitude,
            'expires_at' => self::expiresAt($incident),
            'repeat' => (string) $repeat,
        ];
    }

    private static function expiresAt(Incident $incident): string
    {
        return Carbon::parse($incident->reported_at)
            ->addMinutes(self::ALERT_TTL_MINUTES)
            ->toIso8601String();
    }

    /**
     * Tell the reporter that a responder took their report.
     */
    public static function responderAccepted(Incident $incident, User $responder): void
    {
        PushDispatcher::toUser(
            $incident->reporter_id,
            'Responder accepted',
            $responder->name.' is handling your report.',
            [
                'incident_id' => (string) $incident->id,
                'status' => 'accepted',
            ],
            self::CHANNEL,
        );
    }

    /**
     * Tell the reporter which hospital the patient is being taken to as soon
     * as the responder sets it.
     */
    public static function hospitalAssigned(Incident $incident, Hospital $hospital): void
    {
        PushDispatcher::toUser(
            $incident->reporter_id,
            'Heading to hospital',
            'Patient is being taken to '.$hospital->name,
            [
                'incident_id' => (string) $incident->id,
                'type' => 'hospital_assigned',
                'hospital_id' => (string) $hospital->id,
            ],
            self::CHANNEL,
        );
    }

    /**
     * Tell the reporter how their incident is progressing.
     */
    public static function statusChanged(Incident $incident, string $status): void
    {
        $update = self::STATUS_UPDATES[$status] ?? null;

        if ($update === null) {
            return;
        }

        $incident->loadMissing('hospital:id,name');

        $hospitalName = $incident->hospital?->name;

        PushDispatcher::toUser(
            $incident->reporter_id,
            $update[0],
            str_replace(':hospital', $hospitalName ?? 'the nearest hospital', $update[1]),
            [
                'incident_id' => (string) $incident->id,
                'status' => $status,
            ],
            self::CHANNEL,
        );
    }

    /**
     * Only the barangay reaches a responder before one of them accepts.
     */
    private static function approximateLocation(Incident $incident): string
    {
        $barangayName = $incident->barangay?->name;

        return $barangayName ?? 'Tabuk City';
    }

    private static function summary(Incident $incident): string
    {
        $severity = $incident->severity;

        $typeLabel = array_key_exists($incident->accident_type, self::ACCIDENT_TYPE_LABELS)
            ? self::ACCIDENT_TYPE_LABELS[$incident->accident_type]
            : 'Road accident';

        $severityLabel = $severity === null
            ? 'Severity not set'
            : (array_key_exists($severity, self::SEVERITY_LABELS) ? self::SEVERITY_LABELS[$severity] : $severity);

        return implode(' · ', [
            $typeLabel,
            $severityLabel,
            self::approximateLocation($incident),
        ]);
    }
}
