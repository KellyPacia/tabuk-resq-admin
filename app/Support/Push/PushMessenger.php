<?php

namespace App\Support\Push;

/**
 * Sends Firebase Cloud Messaging notifications and reports the tokens Firebase
 * no longer accepts, so they can be removed from the device token table.
 */
interface PushMessenger
{
    /**
     * @param  list<string>  $tokens
     * @param  array<string, string|int|float>  $data
     * @param  string|null  $priority  Use "high" for urgent alerts, "normal" otherwise.
     * @param  bool  $dataOnly  Send without a notification block so the app's alarm
     *                          service handles it (required for the incident alarm).
     * @return list<string> Tokens Firebase rejected as invalid or unregistered.
     */
    public function send(
        array $tokens,
        string $title,
        string $body,
        array $data = [],
        ?string $channel = null,
        ?string $priority = null,
        bool $dataOnly = false,
    ): array;
}
