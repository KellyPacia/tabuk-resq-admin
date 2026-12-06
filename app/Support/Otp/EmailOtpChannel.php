<?php

namespace App\Support\Otp;

use App\Mail\RegistrationOtpMail;
use Illuminate\Support\Facades\Mail;

class EmailOtpChannel implements OtpDeliveryChannel
{
    public function send(string $destination, string $code, array $context = []): void
    {
        $previousTimeout = ini_get('default_socket_timeout');

        ini_set('default_socket_timeout', '10');

        try {
            Mail::to($destination)->send(new RegistrationOtpMail($code));
        } catch (\Throwable $exception) {
            throw new \RuntimeException(
                __('Unable to send the verification email right now. Please try again later.'),
                0,
                $exception
            );
        } finally {
            if ($previousTimeout !== false) {
                ini_set('default_socket_timeout', (string) $previousTimeout);
            }
        }
    }
}
