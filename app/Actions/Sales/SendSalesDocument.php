<?php

namespace App\Actions\Sales;

use App\Enums\SalesDocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Mail\SalesDocumentMail;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Settings\DocumentSettings;
use App\Support\DocumentNumberer;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sending by e-mail: a draft is issued first, then the entered subject and text
 * are rendered by Twig (number included) and the e-mail is queued,
 * in the same transaction.
 */
final class SendSalesDocument
{
    /** Values that only exist after issuing. */
    private const ISSUE_DEPENDENT = ['numero', 'libelle', 'date', 'date_validite'];

    public function __construct(
        private readonly IssueSalesDocument $issue,
        private readonly DocumentNumberer $numberer,
        private readonly TemplateRenderer $renderer,
        private readonly ContextBuilder $contexts,
    ) {}

    public function handle(SalesDocument $document, string $to, string $subject, string $body): void
    {
        if (! in_array($document->status, [SalesDocumentStatus::Draft, SalesDocumentStatus::Sent], true)) {
            throw LockedDocumentException::invalidTransition($document->label(), __('actions.states.draft_or_sent'));
        }

        // Issuing happens in this transaction: the counter row is created before it.
        if ($document->status === SalesDocumentStatus::Draft) {
            $this->numberer->prepare($document->type->numbered());
        }

        DB::transaction(function () use ($document, $to, $subject, $body): void {
            if ($document->status === SalesDocumentStatus::Draft) {
                $this->issue->handle($document);
            }

            // A resend reuses the terms already attached, even if they have changed since: the
            // owner's own PDF (copied once) or else the current version of the "cgp" template.
            if ($document->terms_template_version_id === null && $document->terms_file_path === null) {
                $ownTerms = app(DocumentSettings::class)->terms_file_path;

                if (filled($ownTerms) && Storage::disk('local')->exists($ownTerms)) {
                    $copy = 'terms/'.Str::uuid().'.pdf';
                    Storage::disk('local')->copy($ownTerms, $copy);
                    $document->forceFill(['terms_file_path' => $copy]);
                } else {
                    $document->forceFill(['terms_template_version_id' => $this->currentTermsVersion($document->documentLocale())->id]);
                }
            }

            [$renderedSubject, $renderedBody] = Locales::forDocuments(function () use ($document, $subject, $body): array {
                $context = $this->contexts->forSalesDocument($document);

                return [$this->renderText($subject, $context), $this->renderText($body, $context)];
            }, $document->documentLocale());

            Mail::to($to)->queue(new SalesDocumentMail($document, $renderedSubject, $renderedBody));

            $document->forceFill(['sent_at' => now()])->save();
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }

    /**
     * Subject and text suggested in the send window, from the "envoi-devis" template.
     * In a draft, values that depend on the number stay as
     * {{ devis.... }} variables: they are completed at send time, once the number is assigned.
     *
     * @return array{to: string|null, subject: string, body: string}
     */
    public function defaults(SalesDocument $document): array
    {
        return Locales::forDocuments(function () use ($document): array {
            $template = Template::forKey('envoi-devis', $document->documentLocale());
            $context = $this->contexts->forSalesDocument($document);

            if ($document->number === null) {
                foreach (self::ISSUE_DEPENDENT as $key) {
                    $context['devis'][$key] = '{{ devis.'.$key.' }}';
                }
            }

            return [
                'to' => $document->contact?->email,
                'subject' => $template->renderSubject($context),
                'body' => TemplateSource::toPlainText($template->render($context)),
            ];
        }, $document->documentLocale());
    }

    /**
     * Shown in the send window when the client's language lacks one of the templates used.
     */
    public function languageWarning(SalesDocument $document): ?string
    {
        return Template::missingLanguageWarning(['envoi-devis', 'cgp'], $document->documentLocale());
    }

    private function currentTermsVersion(string $locale): TemplateVersion
    {
        $template = Template::forKey('cgp', $locale);

        return $template->versions()->where('version', $template->version)->first()
            ?? throw TemplateRenderException::missing('cgp');
    }

    /**
     * Plain text entered in the window: same engine and same sandbox as the templates.
     *
     * @param  array<string, mixed>  $context
     */
    private function renderText(string $text, array $context): string
    {
        return $this->renderer->render(TemplateSource::normalize($text), $context, html: false);
    }
}
