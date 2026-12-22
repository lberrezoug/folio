<?php

namespace App\Pdf;

use App\Enums\SalesDocumentType;
use App\Models\DocumentLayout;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\LegalMentions;
use App\Support\Locales;
use App\Support\Money;

/**
 * PDF of a quote or proforma, conforming to the "Devis" template of the commercial
 * kit. All values are prepared here as strings; the Blade view
 * just displays them escaped.
 */
final class SalesDocumentPdf
{
    use BuildsLetterhead;

    public function __construct(private readonly IdentitySettings $identity) {}

    public function render(SalesDocument $document, ?DocumentLayout $layout = null): string
    {
        $layout ??= $document->resolvedLayout();
        $options = $layout?->layoutOptions();

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($document, $layout, $options): string {
            return app(DompdfRenderer::class)->render($this->html($document, $layout), $options?->bodyFont, $options?->headingFont);
        }, $document->documentLocale());
    }

    public function html(SalesDocument $document, ?DocumentLayout $layout = null): string
    {
        $layout = $this->usableLayout($layout ?? $document->resolvedLayout());

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($document, $layout): string {
            $data = $this->data($document, $layout);

            return $this->freeHtml($layout, $data) ?? view('pdf.sales-document', $data)->render();
        }, $document->documentLocale());
    }

    public function filename(SalesDocument $document): string
    {
        $prefix = $document->type === SalesDocumentType::Quote ? 'devis' : 'proforma';

        return ($document->number ?? "{$prefix}-brouillon-{$document->id}").'.pdf';
    }

    /**
     * @return array<string, mixed>
     */
    public function data(SalesDocument $document, ?DocumentLayout $layout): array
    {
        $document->loadMissing(['company', 'contact', 'lines']);
        $identity = $this->identity;
        $isQuote = $document->type === SalesDocumentType::Quote;

        return $this->letterhead($layout) + $this->client($document->company, $document->contact, $layout) + [
            'heading' => __('client_documents.common.number_heading', ['type' => $document->type->title(), 'number' => $document->number ?? __('client_documents.common.draft')]),
            'headingType' => $document->type->title(),
            'isDraft' => $document->number === null,
            'numberMeta' => self::meta('client_documents.common.number_line', 'number', 'number', $document->number ?? __('client_documents.common.draft')),
            'isQuote' => $isQuote,
            'meta' => array_values(array_filter([
                $document->issued_on === null ? null : self::meta('client_documents.common.date', 'date', 'date', $document->issued_on->format('d/m/Y')),
                $document->valid_until === null ? null : self::meta('client_documents.sales.valid_until', 'valid_until', 'date', $document->valid_until->format('d/m/Y')),
            ])),
            'subject' => $document->subject,
            'rows' => $document->lines->values()->map(fn (SalesDocumentLine $line, int $index): array => [
                'number' => $index + 1,
                'description' => $line->description,
                'quantity' => $line->displayQuantity(),
                'unit' => $line->unit->getLabel(),
                'unitPrice' => $line->unit_price === null ? __('client_documents.common.to_complete') : Money::number($line->unit_price),
                'total' => $line->unit_price === null ? '' : Money::number($line->total),
            ])->all(),
            'total' => Money::format($document->total),
            'totalLine' => __('client_documents.sales.total', ['amount' => Money::format($document->total)]),
            'legal' => [LegalMentions::line('vat'), LegalMentions::amount($isQuote ? 'quote_amount' : 'proforma_amount', $document->total)],
            'paymentTerms' => self::lines($document->payment_terms),
            'bankLines' => filled($identity->rib)
                ? self::information([
                    __('client_documents.sales.pay_by_transfer'),
                    filled($identity->bank_name) ? __('client_documents.common.bank', ['name' => (string) $identity->bank_name]) : null,
                    __('client_documents.common.rib', ['rib' => (string) $identity->rib]),
                ], $layout)
                : [],
        ];
    }
}
