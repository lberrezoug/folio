<?php

namespace App\Pdf;

use App\Enums\InvoiceType;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\LegalMentions;
use App\Support\Locales;
use App\Support\Money;

/**
 * PDF of an invoice and a credit note, conforming to the "Modele de facture" and to the
 * variants of the commercial kit (section 7). Values prepared here as strings;
 * the Blade views display them escaped.
 */
final class InvoicePdf
{
    use BuildsLetterhead;

    public function __construct(private readonly IdentitySettings $identity) {}

    public function render(Invoice $invoice, ?DocumentLayout $layout = null): string
    {
        $layout ??= $invoice->resolvedLayout();
        $options = $layout?->layoutOptions();

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($invoice, $layout, $options): string {
            return app(DompdfRenderer::class)->render($this->html($invoice, $layout), $options?->bodyFont, $options?->headingFont);
        }, $invoice->documentLocale());
    }

    public function html(Invoice $invoice, ?DocumentLayout $layout = null): string
    {
        $layout = $this->usableLayout($layout ?? $invoice->resolvedLayout());

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($invoice, $layout): string {
            $data = $this->invoiceData($invoice, $layout);

            return $this->freeHtml($layout, $data) ?? view('pdf.invoice', $data)->render();
        }, $invoice->documentLocale());
    }

    public function filename(Invoice $invoice): string
    {
        return ($invoice->number ?? "facture-brouillon-{$invoice->id}").'.pdf';
    }

    public function renderCreditNote(CreditNote $creditNote, ?DocumentLayout $layout = null): string
    {
        $layout ??= $creditNote->resolvedLayout();
        $options = $layout?->layoutOptions();

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($creditNote, $layout, $options): string {
            return app(DompdfRenderer::class)->render($this->creditNoteHtml($creditNote, $layout), $options?->bodyFont, $options?->headingFont);
        }, $creditNote->documentLocale());
    }

    public function creditNoteHtml(CreditNote $creditNote, ?DocumentLayout $layout = null): string
    {
        $layout = $this->usableLayout($layout ?? $creditNote->resolvedLayout());

        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($creditNote, $layout): string {
            $data = $this->creditNoteData($creditNote, $layout);

            return $this->freeHtml($layout, $data) ?? view('pdf.credit-note', $data)->render();
        }, $creditNote->documentLocale());
    }

    public function creditNoteFilename(CreditNote $creditNote): string
    {
        return "{$creditNote->number}.pdf";
    }

    /**
     * @return array<string, mixed>
     */
    public function invoiceData(Invoice $invoice, ?DocumentLayout $layout): array
    {
        $invoice->loadMissing(['company', 'contact', 'quote', 'lines']);
        $onReceipt = $invoice->type === InvoiceType::Deposit;
        $dueOn = $invoice->due_on?->format('d/m/Y');
        $position = 0;
        $issuedOn = $invoice->issued_on?->format('d/m/Y');
        $quoteNumber = $invoice->quote?->number;
        $dueLabel = $onReceipt ? __('client_documents.invoice.on_receipt') : $dueOn;

        return $this->letterhead($layout) + $this->clientBlock($invoice->clientDetails(), $layout) + [
            'heading' => __('client_documents.invoice.heading', ['number' => $invoice->number ?? __('client_documents.common.draft')]),
            'headingType' => __('client_documents.invoice.title'),
            'isDraft' => $invoice->number === null,
            'numberMeta' => self::meta('client_documents.common.number_line', 'number', 'number', $invoice->number ?? __('client_documents.common.draft')),
            'meta' => array_values(array_filter([
                $issuedOn ? self::meta('client_documents.common.date', 'date', 'date', $issuedOn) : null,
                $quoteNumber ? self::meta('client_documents.invoice.quote_ref', 'quote_ref', 'number', $quoteNumber) : null,
                $dueLabel ? self::meta('client_documents.invoice.due', 'due', 'date', $dueLabel) : null,
            ])),
            'number' => $invoice->number,
            'subject' => $invoice->subject,
            // A deposit deduction has no number, quantity or unit price.
            'rows' => $invoice->lines->map(function (InvoiceLine $line) use (&$position): array {
                return $line->isDeduction() ? [
                    'number' => '',
                    'description' => $line->description,
                    'quantity' => '',
                    'unit' => '',
                    'unitPrice' => '',
                    'total' => Money::number($line->total),
                ] : [
                    'number' => ++$position,
                    'description' => $line->description,
                    'quantity' => $line->displayQuantity(),
                    'unit' => $line->unit->getLabel(),
                    'unitPrice' => $line->unit_price === null ? __('client_documents.common.to_complete') : Money::number($line->unit_price),
                    'total' => $line->unit_price === null ? '' : Money::number($line->total),
                ];
            })->all(),
            'net' => Money::format($invoice->total),
            'totalLine' => __('client_documents.invoice.net', ['amount' => Money::format($invoice->total)]),
            'transferReference' => $invoice->number ? __('client_documents.invoice.transfer_reference', ['number' => $invoice->number]) : null,
            'legal' => [LegalMentions::line('vat'), LegalMentions::amount('invoice_amount', $invoice->total)],
            'paymentLine' => match (true) {
                $onReceipt => __('client_documents.invoice.pay_on_receipt'),
                $dueOn !== null => __('client_documents.invoice.pay_before', ['date' => $dueOn]),
                default => __('client_documents.invoice.pay'),
            },
            'bankLines' => filled($this->identity->rib) ? self::information([
                __('client_documents.common.holder', ['name' => $this->holderName()]),
                filled($this->identity->bank_name) ? __('client_documents.common.bank', ['name' => (string) $this->identity->bank_name]) : null,
                __('client_documents.common.rib', ['rib' => (string) $this->identity->rib]),
            ], $layout) : [],
            'paymentTerms' => self::lines($invoice->payment_terms),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function creditNoteData(CreditNote $creditNote, ?DocumentLayout $layout): array
    {
        $creditNote->loadMissing(['invoice.company', 'invoice.contact']);
        $invoice = $creditNote->invoice;
        $negative = Money::number($creditNote->amount->negated());

        // The credit note takes over the client as shown on the invoice it corrects.
        return $this->letterhead($layout) + $this->clientBlock($invoice->clientDetails(), $layout) + [
            'heading' => __('client_documents.credit_note.heading', ['number' => $creditNote->number]),
            'headingType' => __('client_documents.credit_note.title'),
            'isDraft' => false,
            'numberMeta' => self::meta('client_documents.common.number_line', 'number', 'number', (string) $creditNote->number),
            'meta' => [self::meta('client_documents.common.date', 'date', 'date', $creditNote->issued_on->format('d/m/Y'))],
            'scope' => __($creditNote->isTotal() ? 'client_documents.credit_note.scope_total' : 'client_documents.credit_note.scope_partial', ['number' => $invoice->number]),
            'reason' => $creditNote->reason,
            'description' => __('client_documents.credit_note.line', ['number' => $invoice->number, 'subject' => $invoice->subject]),
            'lineTotal' => $negative,
            'amount' => "{$negative} DA",
            'totalLine' => __('client_documents.credit_note.amount', ['amount' => "{$negative} DA"]),
            'legal' => [LegalMentions::line('vat'), LegalMentions::amount('credit_note_amount', $creditNote->amount)],
        ];
    }
}
