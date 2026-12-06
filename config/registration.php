<?php

use App\Support\Otp\EmailOtpChannel;
use App\Support\Otp\SmsOtpChannel;

return [

    /*
    |--------------------------------------------------------------------------
    | OTP-required registration
    |--------------------------------------------------------------------------
    |
    | When true, citizens and responder applicants must verify an emailed
    | one-time code before their account is created. The legacy single-step
    | POST /api/register endpoint stays available only when this is false.
    |
    */

    'otp_required' => (bool) env('REGISTRATION_OTP_REQUIRED', true),

    /*
    |--------------------------------------------------------------------------
    | OTP security settings
    |--------------------------------------------------------------------------
    */

    'otp' => [
        'length' => 6,
        'expiry_minutes' => 10,
        'max_attempts' => 5,
        'lock_minutes' => 15,
        'resend_cooldown_seconds' => 60,
        'max_resends_per_hour' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP delivery driver
    |--------------------------------------------------------------------------
    |
    | "email" is implemented; "sms" is a stub so a provider such as Semaphore
    | can be added later without changing the registration endpoints.
    |
    */

    'delivery' => [
        'channel' => env('REGISTRATION_OTP_CHANNEL', 'email'),

        'channels' => [
            'email' => env('REGISTRATION_OTP_EMAIL_CHANNEL', EmailOtpChannel::class),
            'sms' => env('REGISTRATION_OTP_SMS_CHANNEL', SmsOtpChannel::class),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS provider (stub)
    |--------------------------------------------------------------------------
    |
    | No provider keys are hard-coded here. Fill these in only when the SMS
    | channel is implemented.
    |
    */

    'sms' => [
        'provider' => env('SMS_PROVIDER'),
        'api_key' => env('SMS_API_KEY'),
        'sender_name' => env('SMS_SENDER_NAME'),
    ],

];
