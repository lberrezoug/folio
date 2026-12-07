<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * Invitation to join Folio. Encrypted job: the link contains the token and must not
 * remain in clear in the jobs table. If sending fails, the failure is noted in
 * the log; the link shown on the inviter's screen remains usable.
 */
class UserInvitationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $inviteeName,
        public string $url,
        public string $inviterName,
        public string $expiresAtLabel,
        public int $invitationId,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.invitation.subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.security-alert', with: ['paragraphs' => [
            __('mail.invitation.greeting', ['name' => $this->inviteeName]),
            '',
            __('mail.invitation.invited_by', ['inviter' => $this->inviterName]),
            __('mail.invitation.open_link', ['expires' => $this->expiresAtLabel]),
            $this->url,
            '',
            __('mail.invitation.two_factor'),
            __('mail.invitation.ignore'),
        ]]);
    }

    public function failed(Throwable $exception): void
    {
        activity('security')
            ->event('failed')
            ->withProperties(['invitation' => $this->invitationId])
            ->log('Envoi de l\'invitation échoué');
    }
}
