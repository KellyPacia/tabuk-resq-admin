<?php

namespace App\Support\Push;

use App\Models\Advisory;
use App\Models\DeviceToken;
use Illuminate\Support\Str;

/**
 * Pushes a published advisory to every device that registered for alerts.
 */
final class AdvisoryNotifier
{
    /**
     * Android channel the mobile app registers for advisories.
     */
    private const CHANNEL = 'advisories';

    public static function published(Advisory $advisory): void
    {
        /** @var list<string> $tokens */
        $tokens = DeviceToken::query()
            ->distinct()
            ->pluck('token')
            ->all();

        $body = Str::limit(
            trim((string) preg_replace('/\s+/', ' ', $advisory->message)),
            120,
        );

        PushDispatcher::send(
            $tokens,
            $advisory->title,
            $body !== '' ? $body : $advisory->title,
            [
                'advisory_id' => (string) $advisory->id,
                'severity' => $advisory->severity,
                'type' => 'advisory',
            ],
            self::CHANNEL,
            $advisory->severity === Advisory::SEVERITY_CRITICAL ? 'high' : 'normal',
        );
    }
}
