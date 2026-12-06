<?php

namespace App\Support\Otp;

class OtpDeliveryManager
{
    public function channel(): OtpDeliveryChannel
    {
        $name = (string) config('registration.delivery.channel', 'email');

        $class = (string) config("registration.delivery.channels.{$name}");

        if ($class === '' || ! class_exists($class)) {
            throw new \RuntimeException("OTP delivery channel [{$name}] is not configured.");
        }

        $channel = app($class);

        if (! $channel instanceof OtpDeliveryChannel) {
            throw new \RuntimeException("OTP delivery channel [{$name}] is invalid.");
        }

        return $channel;
    }
}
