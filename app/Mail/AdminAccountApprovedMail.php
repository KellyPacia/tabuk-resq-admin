<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminAccountApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name)
    {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your admin account has been approved'),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.admin-account-approved',
            html: 'mail.admin-account-approved',
        );
    }
}
