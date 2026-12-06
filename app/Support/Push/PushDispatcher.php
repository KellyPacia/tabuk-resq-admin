<?php

namespace App\Support\Push;

use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;

/**
 * Queues device pushes so an API response never waits on Firebase. When the
 * queue is configured as sync, or FCM_SYNC is on because no worker is running,
 * the notification is delivered inside the request instead.
 */
final class PushDispatcher
{
    /**
     * @param  array<string, string|int|float>  $data
     */
    public static function toUser(
        ?int $userId,
        string $title,
        string $body,
        array $data = [],
        ?string $channel = null,
        ?string $priority = null,
        bool $dataOnly = false,
    ): void {
        if ($userId === null) {
            return;
        }

        /** @var list<string> $tokens */
        $tokens = DeviceToken::query()
            ->where('user_id', $userId)
            ->pluck('token')
            ->all();

        self::send($tokens, $title, $body, $data, $channel, $priority, $dataOnly);
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string|int|float>  $data
     */
    public static function send(
        array $tokens,
        string $title,
        string $body,
        array $data = [],
        ?string $channel = null,
        ?string $priority = null,
        bool $dataOnly = false,
    ): void {
        if ($tokens === []) {
            return;
        }

        $job = new SendPushNotification($tokens, $title, $body, $data, $channel, $priority, $dataOnly);

        if (self::shouldRunInline()) {
            dispatch_sync($job);

            return;
        }

        dispatch($job)->afterCommit();
    }

    /**
     * Sync when the queue cannot deliver on its own: the sync connection, or
     * FCM_SYNC when a deployment runs without a queue worker.
     */
    public static function shouldRunInline(): bool
    {
        return (bool) config('push.sync') || config('queue.default') === 'sync';
    }
}
