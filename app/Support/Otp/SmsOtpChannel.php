<?php

namespace App\Support\Otp;

class SmsOtpChannel implements OtpDeliveryChannel
{
    public function send(string $destination, string $code, array $context = []): void
    {
        // Stub: implement a provider such as Semaphore here without changing
        // the registration endpoints. No provider keys are hard-coded.
        throw new \RuntimeException('SMS OTP delivery is not configured.');
    }
}
