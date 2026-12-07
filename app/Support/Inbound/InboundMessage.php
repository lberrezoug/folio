<?php

namespace App\Support\Inbound;

use Carbon\CarbonImmutable;

/**
 * A message read from the inbound mailbox, independent of the IMAP library.
 * Header names are lower-case.
 */
final readonly class InboundMessage
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public ?string $messageId,
        public string $fromEmail,
        public string $fromName,
        public ?string $replyToEmail,
        public string $subject,
        public string $text,
        public CarbonImmutable $receivedAt,
        public array $headers = [],
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Stable fingerprint used to never import a message twice. The sender is part
     * of it: a forged Message-ID from someone else cannot hide a genuine message.
     */
    public function fingerprint(): string
    {
        $id = trim((string) $this->messageId, " \t<>");
        $from = strtolower($this->fromEmail);

        return hash('sha256', $id !== ''
            ? 'id:'.strtolower($id).'|'.$from
            : 'raw:'.$from.'|'.$this->receivedAt->toIso8601String().'|'.$this->subject.'|'.$this->text);
    }
}
