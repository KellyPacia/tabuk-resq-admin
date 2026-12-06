<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Support\Push\PushMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 15];

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string|int|float>  $data
     */
    public function __construct(
        public array $tokens,
        public string $title,
        public string $body,
        public array $data = [],
        public ?string $channel = null,
        public ?string $priority = null,
        public bool $dataOnly = false,
    ) {}

    public function handle(PushMessenger $messenger): void
    {
        $invalidTokens = $messenger->send(
            $this->tokens,
            $this->title,
            $this->body,
            $this->data,
            $this->channel,
            $this->priority,
            $this->dataOnly,
        );

        if ($invalidTokens !== []) {
            DeviceToken::query()->whereIn('token', $invalidTokens)->delete();
        }
    }
}
