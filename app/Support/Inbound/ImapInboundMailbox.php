<?php

namespace App\Support\Inbound;

use App\Settings\InboundMailSettings;
use Carbon\CarbonImmutable;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Inbound mailbox over IMAP with implicit TLS only (port 993, certificate and
 * host name verified), via directorytree/imapengine (no ext-imap needed).
 * Sizes are read first: a message above MAX_SIZE is set aside unread. A
 * processed message goes to the processed folder, a failing one to the failures
 * folder; when the server cannot move it, it is marked as read (the fingerprint
 * prevents any duplicate anyway).
 */
final class ImapInboundMailbox implements InboundMailbox
{
    /** Headers kept for the automatic-message detection. */
    private const HEADERS = ['auto-submitted', 'x-autoreply', 'x-autorespond', 'precedence', 'content-type'];

    public const MAX_SIZE = 2 * 1024 * 1024;

    public const FAILURES_FOLDER = 'Folio-Echecs';

    public function __construct(
        private readonly MailboxInterface $mailbox,
        private readonly string $folder,
        private readonly string $processedFolder,
    ) {}

    public static function fromSettings(InboundMailSettings $settings): self
    {
        $credentials = $settings->credentials();

        return new self(new Mailbox([
            'host' => (string) $credentials['host'],
            'port' => $settings->port,
            'encryption' => 'ssl',
            'username' => (string) $credentials['username'],
            'password' => (string) $credentials['password'],
            'validate_cert' => true,
            'timeout' => 30,
        ]), $settings->folder, $settings->processed_folder);
    }

    public function pending(int $limit): iterable
    {
        $folder = $this->mailbox->folders()->find($this->folder)
            ?? throw new RuntimeException("IMAP folder not found: {$this->folder}");
        $processed = $this->mailbox->folders()->firstOrCreate($this->processedFolder)->path();
        $failures = $this->mailbox->folders()->firstOrCreate(self::FAILURES_FOLDER)->path();

        // Headers, flags and sizes first: bodies are fetched one by one, small ones only.
        $summaries = $folder->messages()->withFlags()->withSize()->oldest()->limit($limit)->get();

        foreach ($summaries as $summary) {
            if (($summary->size() ?? 0) > self::MAX_SIZE) {
                self::moveOrMark($summary, $failures);

                continue;
            }

            $message = $folder->messages()->withHeaders()->withBody()->withFlags()->find($summary->uid()) ?? $summary;

            yield new PendingInboundMessage(
                self::toInbound($message),
                fn () => self::moveOrMark($message, $processed),
                fn () => self::moveOrMark($message, $failures),
            );
        }
    }

    private static function moveOrMark(MessageInterface $message, string $folder): void
    {
        if (method_exists($message, 'move')) {
            $message->move($folder, expunge: true);

            return;
        }

        $message->markSeen();
    }

    public function check(): string
    {
        $folder = $this->mailbox->folders()->find($this->folder)
            ?? throw new RuntimeException("Dossier IMAP introuvable : {$this->folder}");

        return "Connexion réussie : dossier {$folder->path()}.";
    }

    public static function toInbound(MessageInterface $message): InboundMessage
    {
        $headers = [];
        foreach (self::HEADERS as $name) {
            $value = $message->header($name)?->getValue();
            if ($value !== null) {
                $headers[$name] = (string) $value;
            }
        }

        $text = $message->text();
        if (blank($text)) {
            $html = (string) $message->html();
            // Script and style contents are not text: removed with their tags.
            $html = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
            // In HTML, raw line breaks and indentation are plain spaces; only tags break lines.
            $html = (string) preg_replace('/\s+/u', ' ', $html);
            // Two-cell table rows (label, value) become "label : value" lines.
            $html = (string) preg_replace('#</t[hd]>\s*<t[hd][^>]*>#i', ' : ', $html);
            $html = (string) preg_replace('#<br\s*/?>|</p>|</div>|</li>|</tr>#i', "\n", $html);
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $date = $message->date();

        return new InboundMessage(
            messageId: $message->messageId(),
            fromEmail: Str::lower((string) $message->from()?->email()),
            fromName: (string) $message->from()?->name(),
            replyToEmail: $message->replyTo()?->email(),
            subject: (string) $message->subject(),
            text: trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", (string) $text))),
            receivedAt: $date !== null ? CarbonImmutable::instance($date) : CarbonImmutable::now(),
            headers: $headers,
        );
    }
}
