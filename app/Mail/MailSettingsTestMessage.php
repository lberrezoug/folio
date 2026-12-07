<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent synchronously from Settings > E-mail to check the SMTP account; any
 * transport error is shown to the owner.
 */
class MailSettingsTestMessage extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.test.subject'));
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>'.__('mail.test.body').'</p>');
    }
}
