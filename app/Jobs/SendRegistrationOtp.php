<?php

namespace App\Jobs;

use App\Support\Otp\OtpDeliveryManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendRegistrationOtp implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $destination,
        public string $code,
    ) {}

    public function handle(OtpDeliveryManager $manager): void
    {
        $manager->channel()->send($this->destination, $this->code, [
            'purpose' => 'registration',
        ]);
    }
}
