<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * The sign-in code by e-mail. Sent at once, never queued: a code that arrives late is useless. The subject does
 * not carry the code, and nothing here is written to a log.
 */
class LoginCodeNotification extends Notification
{
    public function __construct(
        #[SensitiveParameter]
        public string $code,
        public int $codeExpiryMinutes,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mfa.email.subject'))
            ->line(__('mfa.email.intro'))
            ->line(__('mfa.email.code', ['code' => $this->code]))
            ->line(trans_choice('mfa.email.expires', $this->codeExpiryMinutes, ['minutes' => $this->codeExpiryMinutes]))
            ->line(__('mfa.email.not_you'));
    }
}
