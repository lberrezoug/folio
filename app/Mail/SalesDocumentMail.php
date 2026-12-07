<?php

namespace App\Mail;

use App\Models\SalesDocument;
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
use Illuminate\Support\Facades\Storage;

/**
 * Sending of a quote or proforma, PDF attached. Queued
 * (database connection); the PDF is rendered by the worker at sending time.
 * The job is encrypted: the contact's address, encrypted in the database, and the text
 * never appear in clear in the jobs and failed_jobs tables.
 * The text, already completed, is displayed escaped line by line.
 */
class SalesDocumentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public SalesDocument $document,
        string $subject,
        public string $body,
    ) {
        $this->subject = $subject;
        // Sent to a client: rendered (attachments included) in the document's language.
        $this->locale($document->documentLocale());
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
        $pdf = app(SalesDocumentPdf::class);

        $attachments = [
            Attachment::fromData(fn (): string => $pdf->render($this->document), $pdf->filename($this->document))
                ->withMime('application/pdf'),
        ];

        // T&Cs of the version recorded at sending (absent from documents predating templates).
        $terms = $this->document->termsVersion;

        if ($terms !== null) {
            $termsPdf = app(TermsPdf::class);

            $attachments[] = Attachment::fromData(fn (): string => $termsPdf->render($terms), $termsPdf->filename($terms))
                ->withMime('application/pdf');
        }

        // Or the owner's own terms, copied when the quote was first sent.
        $ownTerms = $this->document->terms_file_path;

        if ($ownTerms !== null && Storage::disk('local')->exists($ownTerms)) {
            $attachments[] = Attachment::fromStorageDisk('local', $ownTerms)
                ->as(__('client_documents.terms.filename').'.pdf')
                ->withMime('application/pdf');
        }

        return $attachments;
    }
}
