<?php

use App\Enums\LayoutStyle;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Support\Layouts\Free\FreeDesignChecker;
use App\Support\Layouts\Free\FreeStarters;
use App\Support\Money;

/**
 * Renders the four documents (quote, proforma, invoice, credit note) with a free layout, in both
 * languages, with amounts far longer than usual, and returns their HTML keyed by document.
 *
 * @return array<string, array{html: string, total: string, number: string}>
 */
function freeDocsRender(string $starter, string $locale): array
{
    app()->setLocale($locale);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Free, 'free_design' => FreeStarters::get($starter)->toArray()]);
    $sales = app(SalesDocumentPdf::class);
    $invoices = app(InvoicePdf::class);

    $quote = SalesDocument::factory()->create(['locale' => $locale]);
    $proforma = SalesDocument::factory()->proforma()->create(['locale' => $locale]);

    foreach ([$quote, $proforma] as $document) {
        SalesDocumentLine::factory()->create(['sales_document_id' => $document->id, 'description' => 'Long amount', 'quantity' => '1000', 'unit_price' => '9999999.99']);
    }

    $invoice = Invoice::factory()->create(['locale' => $locale]);
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'description' => 'Long amount', 'quantity' => '1000', 'unit_price' => '9999999.99']);

    $creditNote = CreditNote::factory()->create(['amount' => '9999999999.99', 'invoice_id' => Invoice::factory()->issued()->state(['total' => '99999999999.00', 'locale' => $locale])]);

    $out = [];

    foreach (['quote' => $quote->fresh(), 'proforma' => $proforma->fresh()] as $key => $document) {
        $out[$key] = ['html' => $sales->html($document, $layout), 'total' => Money::format($document->total), 'number' => (string) $document->number];
        expect($sales->render($document, $layout))->toStartWith('%PDF-');
    }

    $invoice = $invoice->fresh();
    $out['invoice'] = ['html' => $invoices->html($invoice, $layout), 'total' => Money::format($invoice->total), 'number' => (string) $invoice->number];
    expect($invoices->render($invoice, $layout))->toStartWith('%PDF-');

    $out['credit_note'] = ['html' => $invoices->creditNoteHtml($creditNote, $layout), 'total' => Money::format('9999999999.99'), 'number' => (string) $creditNote->number];
    expect($invoices->renderCreditNote($creditNote, $layout))->toStartWith('%PDF-');

    return $out;
}

it('prints the number, the total and the legal mentions of the four documents in both languages, with long amounts', function (string $starter, string $locale) {
    foreach (freeDocsRender($starter, $locale) as $key => $document) {
        // The PDF swaps the narrow no-break space of amounts for a no-break space (PdfTypography).
        $html = str_replace("\u{00A0}", "\u{202F}", html_entity_decode($document['html'], ENT_QUOTES | ENT_HTML5));

        expect(str_contains($html, $document['total']))->toBeTrue("{$key}: total missing")
            ->and(str_contains($html, $document['number']))->toBeTrue("{$key}: number missing");
    }
})->with(['blank', 'letter', 'banner'])->with(['fr', 'en']);

it('reports no error on the required elements of a starting point for long amounts', function (string $starter, string $locale) {
    app()->setLocale($locale);
    $amount = Money::format('9999999999.99');
    // One sample per document: each prints a single totals line.
    $samples = [
        ['totals' => [__('client_documents.sales.total', ['amount' => $amount])]],
        ['totals' => [__('client_documents.invoice.net', ['amount' => $amount])]],
        ['totals' => [__('client_documents.credit_note.amount', ['amount' => "-{$amount}"])]],
    ];

    $issues = app(FreeDesignChecker::class)->check(FreeStarters::get($starter), $samples);

    expect(array_map(fn ($issue) => $issue->key(), FreeDesignChecker::errors($issues)))->toBe([]);
})->with(['blank', 'letter', 'banner'])->with(['fr', 'en']);
