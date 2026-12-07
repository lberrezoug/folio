<?php

namespace App\Mail;

use App\Models\DocumentVersion;
use App\Pdf\SalesDocumentPdf;
use App\Pdf\TermsPdf;
use App\Settings\IdentitySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * E-mail sending a finalized document: the version's stored PDF, then the quote
 * (and its general terms if they are already frozen on the quote).
 */
class DocumentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Version whose sending trace is cancelled if the e-mail fails. Property with a
     * default value: a message queued before a deployment is deserialized without it.
     */
    public ?int $versionId = null;

    public function __construct(
        public DocumentVersion $version,
        string $subject,
        public string $body,
    ) {
        $this->subject = $subject;
        $this->versionId = $version->id;
        $this->afterCommit();
        // Sent to a client: rendered (attachments included) in the document's language.
        $this->locale($version->document->documentLocale());
    }

    public function envelope(): Envelope
    {
        $replyTo = app(IdentitySettings::class)->email;

        return new Envelope(
            subject: $this->subject,
            replyTo: filled($replyTo) ? [$replyTo] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.sales-document',
            with: ['paragraphs' => preg_split('/\R/', $this->body) ?: []],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $attachments = [
            // Read at sending time, fingerprint re-checked: a tampered file makes the message fail.
            Attachment::fromData(fn (): string => $this->version->readPdf(), $this->version->filename())
                ->withMime('application/pdf'),
        ];

        $quote = $this->version->document->quote;

        if ($quote !== null) {
            $pdf = app(SalesDocumentPdf::class);
            $attachments[] = Attachment::fromData(fn (): string => $pdf->render($quote), $pdf->filename($quote))
                ->withMime('application/pdf');

            $terms = $quote->termsVersion;

            if ($terms !== null) {
                $termsPdf = app(TermsPdf::class);
                $attachments[] = Attachment::fromData(fn (): string => $termsPdf->render($terms), $termsPdf->filename($terms))
                    ->withMime('application/pdf');
            }
        }

        return $attachments;
    }

    /**
     * The e-mail was not sent: the version is no longer marked as sent.
     */
    public function failed(Throwable $exception): void
    {
        if ($this->versionId === null) {
            return;
        }

        DocumentVersion::query()
            ->whereKey($this->versionId)
            ->get()
            ->each(fn (DocumentVersion $version) => $version->forceFill(['sent_at' => null, 'sent_to' => null])->save());
    }
}
