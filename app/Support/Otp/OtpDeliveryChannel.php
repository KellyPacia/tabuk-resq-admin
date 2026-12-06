<?php

namespace App\Support\Otp;

interface OtpDeliveryChannel
{
    /**
     * Deliver a one-time code to the given destination.
     *
     * @param  array<string, mixed>  $context
     */
    public function send(string $destination, string $code, array $context = []): void;
}
