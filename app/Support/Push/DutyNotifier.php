<?php

namespace App\Support\Push;

use App\Models\User;

/**
 * Tells a responder's phone that an administrator or the incident workflow
 * changed their duty state, so the app does not keep showing a stale badge.
 */
final class DutyNotifier
{
    /**
     * Android channel the mobile app registers for incident and duty updates.
     */
    private const CHANNEL = 'incident_alerts';

    public static function changed(User $responder, string $dutyStatus): void
    {
        $onDuty = $dutyStatus !== 'off_duty';

        PushDispatcher::toUser(
            $responder->id,
            'Duty status updated',
            $onDuty
                ? 'You are now ON DUTY (set by CDRRMO)'
                : 'You are now OFF DUTY (set by CDRRMO)',
            [
                'type' => 'duty_changed',
                'duty_status' => $dutyStatus,
            ],
            self::CHANNEL,
            'high',
        );
    }
}
