<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Enums\SalesDocumentType;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Settings\IdentitySettings;

beforeEach(function () {
    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->nif = '000016000123456';
    $identity->rib = '00100123000012345678';
    $identity->primary_color = '#0f766e';
    $identity->save();
});

function layoutQuote(): SalesDocument
{
    $quote = SalesDocument::factory()->create(['subject' => 'Audit annuel']);
    SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id, 'description' => 'Diagnostic']);

    return $quote->fresh();
}

function layoutInvoice(): Invoice
{
    $invoice = Invoice::factory()->create(['subject' => 'Audit annuel']);
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'description' => 'Diagnostic']);

    return $invoice->fresh();
}

/**
 * Visible text of the HTML, one entry per piece of information (a style may print them
 * on one line with separators or one per line), order and styling ignored.
 */
function layoutTexts(string $html): array
{
    $body = preg_replace('#<(style|head)\b.*?</\1>#s', '', $html);
    $texts = array_values(array_filter(array_map('trim', preg_split('/<[^>]+>| · /u', (string) $body) ?: []), 'strlen'));
    sort($texts);

    return $texts;
}

it('shows the same information in every style', function (string $style) {
    $quote = layoutQuote();
    $invoice = layoutInvoice();
    $creditNote = CreditNote::factory()->create();
    // The table of dates words them differently: it has its own tests.
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::from($style), 'options' => ['dates_table' => 'no']]);
    $reference = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Classic, 'options' => ['dates_table' => 'no']]);
    $sales = app(SalesDocumentPdf::class);
    $invoices = app(InvoicePdf::class);

    expect(layoutTexts($sales->html($quote, $layout)))->toBe(layoutTexts($sales->html($quote, $reference)))
        ->and(layoutTexts($invoices->html($invoice, $layout)))->toBe(layoutTexts($invoices->html($invoice, $reference)))
        ->and(layoutTexts($invoices->creditNoteHtml($creditNote, $layout)))->toBe(layoutTexts($invoices->creditNoteHtml($creditNote, $reference)));
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('renders every style as a PDF', function (string $style) {
    $layout = DocumentLayout::factory()->make([
        'base_style' => LayoutStyle::from($style), 'options' => ['logo_position' => 'right', 'footer' => 'Merci', 'body_font' => 'inter'],
    ]);

    expect(app(SalesDocumentPdf::class)->render(layoutQuote(), $layout))->toStartWith('%PDF-')
        ->and(app(InvoicePdf::class)->render(layoutInvoice(), $layout))->toStartWith('%PDF-');
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('leaves documents unchanged under the Default style with default options', function () {
    $quote = layoutQuote();
    $pdf = app(SalesDocumentPdf::class);

    expect($pdf->html($quote, DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed])))->toBe($pdf->html($quote));
});

it('applies the default layout of the document type', function () {
    DocumentLayout::factory()->create(['options' => ['color' => '#aa0011']])->makeDefaultFor(LayoutDocumentType::Invoice);

    expect(app(InvoicePdf::class)->html(layoutInvoice()))->toContain('#aa0011')->not->toContain('#0f766e')
        ->and(app(SalesDocumentPdf::class)->html(layoutQuote()))->toContain('#0f766e')->not->toContain('#aa0011');
});

it('tells quotes and proformas apart', function () {
    DocumentLayout::factory()->create(['options' => ['color' => '#aa0011']])->makeDefaultFor(LayoutDocumentType::Proforma);
    $proforma = SalesDocument::factory()->create(['type' => SalesDocumentType::Proforma]);

    expect(app(SalesDocumentPdf::class)->html($proforma))->toContain('#aa0011')
        ->and(app(SalesDocumentPdf::class)->html(layoutQuote()))->not->toContain('#aa0011');
});

it('can hide the line numbers and the signature box', function () {
    $layout = DocumentLayout::factory()->make(['options' => ['line_numbers' => false, 'signature_box' => false]]);
    $quote = layoutQuote();
    $html = app(SalesDocumentPdf::class)->html($quote, $layout);

    expect($html)->not->toContain('<th>N°</th>')->not->toContain('class="signature"')->toContain('Diagnostic')
        ->and(app(InvoicePdf::class)->html(layoutInvoice(), $layout))->not->toContain('<th>N°</th>');
});

it('prints the footer as escaped plain text', function () {
    $layout = DocumentLayout::factory()->make(['options' => ['footer' => '<img src=x> Merci']]);

    expect(app(SalesDocumentPdf::class)->html(layoutQuote(), $layout))
        ->toContain('&lt;img src=x&gt; Merci')->not->toContain('<img src=x>');
});

it('lays out the detailed style as a ruled title, two parties columns and a summary', function () {
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed]);
    $quote = app(SalesDocumentPdf::class)->html(layoutQuote(), $layout);

    expect($quote)->toContain('class="parties"')->toContain('class="summary"')->toContain('class="rule"')
        ->and(app(InvoicePdf::class)->html(layoutInvoice(), $layout))->toContain('class="parties"')->toContain('class="summary"')
        ->and(app(InvoicePdf::class)->creditNoteHtml(CreditNote::factory()->create(), $layout))->toContain('class="parties"');
});

it('numbers the invoice lines one after the other', function () {
    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->count(3)->sequence(['position' => 0], ['position' => 1], ['position' => 2])
        ->create(['invoice_id' => $invoice->id]);

    preg_match_all('#<tr>\s*<td>(\d+)</td>#', app(InvoicePdf::class)->html($invoice->fresh()), $matches);

    expect($matches[1])->toBe(['1', '2', '3']);
});

it('keeps the client box inside the page', function () {
    expect(app(InvoicePdf::class)->html(layoutInvoice()))->not->toContain('width: 60%');
});

it('writes the late payment sentence in the language of the client', function () {
    $invoice = Invoice::factory()->for(Company::factory()->create(['locale' => 'en']))->create();

    expect(app(InvoicePdf::class)->html($invoice))
        ->toContain('In case of late payment, article 7 of the general terms applies.')
        ->not->toContain('En cas de retard');
});
