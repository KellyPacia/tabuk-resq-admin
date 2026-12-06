<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your TABUK RESQ verification code'),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.registration-otp',
            html: 'mail.registration-otp',
        );
    }
}
