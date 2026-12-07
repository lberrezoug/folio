<?php

namespace App\Actions\Documents;

use App\Documents\Blocks\BlockText;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\TemplateRenderException;
use App\Mail\DocumentMail;
use App\Models\DocumentVersion;
use App\Models\Template;
use App\Support\DocumentNumberer;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the latest finalized version of a document by e-mail, with the quote attached.
 * The customer only receives PDFs: the attached file is the one that was finalized, byte for byte.
 */
final class SendDocumentVersion
{
    public const TEMPLATE_KEY = 'proposition-envoi';

    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly ContextBuilder $contexts,
    ) {}

    /**
     * Suggested recipient, subject and text, drawn from the "Envoi de la proposition" e-mail template.
     *
     * @return array{to: string|null, subject: string, body: string}
     *
     * @throws TemplateRenderException
     */
    public function defaults(DocumentVersion $version): array
    {
        $document = $version->document;

        return Locales::forDocuments(function () use ($version, $document): array {
            $template = Template::forKey(self::TEMPLATE_KEY, $document->documentLocale());
            $context = $this->context($version);

            return [
                'to' => $document->quote->contact->email ?? $document->contact?->email,
                'subject' => $template->renderSubject($context),
                'body' => TemplateSource::toPlainText($template->render($context)),
            ];
        }, $document->documentLocale());
    }

    public function languageWarning(DocumentVersion $version): ?string
    {
        return Template::missingLanguageWarning([self::TEMPLATE_KEY], $version->document->documentLocale());
    }

    /**
     * @throws DocumentException
     * @throws TemplateRenderException
     */
    public function handle(DocumentVersion $version, string $to, string $subject, string $body): void
    {
        $document = $version->document;

        if ($document->status !== DocumentStatus::Finalized) {
            throw DocumentException::notFinalized();
        }

        if ($document->latestVersion()?->is($version) !== true) {
            throw DocumentException::notLatestVersion();
        }

        // The file must be the one from finalization (hash), and the quote must not have
        // changed: it is attached as it is today, next to frozen pricing.
        $version->readPdf();

        $quote = $document->quote;
        $frozenTotal = $version->pricing['total_raw'] ?? null;

        if ($quote !== null && is_string($frozenTotal) && ! BigDecimal::of($quote->total)->isEqualTo($frozenTotal)) {
            throw DocumentException::quoteChanged();
        }

        [$subject, $body] = Locales::forDocuments(function () use ($version, $subject, $body): array {
            $context = $this->context($version);

            return [$this->renderText($subject, $context), $this->renderText($body, $context)];
        }, $document->documentLocale());
        $left = BlockText::countIn($subject."\n".$body);

        if ($left > 0) {
            throw DocumentException::emailFieldsLeft($left);
        }

        DB::transaction(function () use ($version, $to, $subject, $body): void {
            Mail::to($to)->queue(new DocumentMail($version, $subject, $body));

            $version->forceFill(['sent_at' => now(), 'sent_to' => $to])->save();
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function context(DocumentVersion $version): array
    {
        $document = $version->document;

        return $document->quote !== null
            ? $this->contexts->forSalesDocument($document->quote)
            : $this->contexts->forCompany($document->company, $document->contact);
    }

    /**
     * @param  array<string, array<string, string>>  $context
     */
    private function renderText(string $text, array $context): string
    {
        return $this->renderer->render(TemplateSource::normalize($text), $context, html: false);
    }
}
