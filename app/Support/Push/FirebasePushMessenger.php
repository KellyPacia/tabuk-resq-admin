<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Delivers messages through the Firebase Cloud Messaging HTTP v1 API.
 */
class FirebasePushMessenger implements PushMessenger
{
    /**
     * FCM error codes that mean the token can never be used again.
     *
     * @var list<string>
     */
    private const INVALID_TOKEN_CODES = ['UNREGISTERED', 'INVALID_ARGUMENT', 'SENDER_ID_MISMATCH'];

    public function __construct(private readonly FirebaseAccessToken $accessToken) {}

    public function send(
        array $tokens,
        string $title,
        string $body,
        array $data = [],
        ?string $channel = null,
        ?string $priority = null,
        bool $dataOnly = false,
    ): array {
        $tokens = array_values(array_unique(array_filter($tokens, fn (string $token): bool => $token !== '')));

        if ($tokens === []) {
            return [];
        }

        try {
            $accessToken = $this->accessToken->token();
            $endpoint = sprintf(
                'https://fcm.googleapis.com/v1/projects/%s/messages:send',
                $this->accessToken->projectId(),
            );
        } catch (FirebaseNotConfigured $exception) {
            // A missing service account must never break publishing.
            Log::warning('Firebase push skipped: '.$exception->getMessage());

            return [];
        }

        $invalidTokens = [];

        foreach ($tokens as $token) {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, [
                    'message' => $this->message($token, $title, $body, $data, $channel, $priority, $dataOnly),
                ]);

            if ($response->successful()) {
                continue;
            }

            $errorCode = (string) (
                $response->json('error.details.0.errorCode')
                ?? $response->json('error.status')
                ?? ''
            );

            if (in_array($errorCode, self::INVALID_TOKEN_CODES, true)) {
                $invalidTokens[] = $token;

                continue;
            }

            Log::warning('Firebase push failed.', [
                'status' => $response->status(),
                'error' => $errorCode !== '' ? $errorCode : 'unknown',
            ]);
        }

        return $invalidTokens;
    }

    /**
     * @param  array<string, string|int|float>  $data
     * @return array<string, mixed>
     */
    private function message(
        string $token,
        string $title,
        string $body,
        array $data,
        ?string $channel,
        ?string $priority,
        bool $dataOnly,
    ): array {
        // FCM data values must be strings.
        $payload = array_map(static fn ($value): string => (string) $value, $data);
        $isNormalPriority = $priority === 'normal';

        if ($dataOnly) {
            // A data message wakes the app so its own alarm service can ring,
            // even when the app is in the background.
            return [
                'token' => $token,
                'data' => $payload,
                'android' => [
                    'priority' => 'high',
                    'ttl' => '600s',
                    'data' => ['channel_id' => $channel ?? 'incident_alarm'],
                ],
                'apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                        'apns-push-type' => 'background',
                    ],
                    'payload' => ['aps' => ['content-available' => 1]],
                ],
            ];
        }

        $androidNotification = ['sound' => 'default'];

        if ($channel !== null) {
            $androidNotification['channel_id'] = $channel;
        }

        return [
            'token' => $token,
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
            'data' => $payload,
            'android' => [
                'priority' => $isNormalPriority ? 'normal' : 'high',
                'notification' => $androidNotification,
            ],
            'apns' => [
                'headers' => ['apns-priority' => $isNormalPriority ? '5' : '10'],
                'payload' => ['aps' => ['sound' => 'default']],
            ],
        ];
    }
}
