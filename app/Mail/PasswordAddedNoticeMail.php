<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordAddedNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('A password was added to your Hub account'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.password-added-notice',
            text: 'mail.password-added-notice-text',
        );
    }
}
