<?php

namespace App\Mail;

use App\Settings\IdentitySettings;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Mission follow-up e-mail (weekly update), without attachment. Encrypted
 * job like SalesDocumentMail; displayed text escaped line by line.
 */
class MissionUpdateMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(string $subject, public string $body, ?string $locale = null)
    {
        $this->subject = $subject;

        // Queued only if the action's transaction is committed:
        // a failure of the exchange note sends no e-mail.
        $this->afterCommit();
        // Sent to a client: rendered in the client's language.
        $this->locale(Locales::forClient($locale));
    }

    public function envelope(): Envelope
    {
        $replyTo = app(IdentitySettings::class)->email;

        return new Envelope(subject: $this->subject, replyTo: filled($replyTo) ? [$replyTo] : []);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.mission-update',
            with: ['paragraphs' => preg_split('/\R/', $this->body) ?: []],
        );
    }
}
