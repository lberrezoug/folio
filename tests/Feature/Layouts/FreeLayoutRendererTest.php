<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Enums\PdfFont;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\FontMetrics;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Settings\DocumentSettings;
use App\Settings\IdentitySettings;
use App\Support\Layouts\Free\FreeStarters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->nif = '000016000123456';
    $identity->rib = '00100123000012345678';
    $identity->address = '12 rue des Lilas, Alger';
    $identity->phone = '0555 12 34 56';
    $identity->primary_color = '#0f766e';
    $identity->save();
});

/**
 * A valid design: the required elements below the table, plus the given extra elements.
 *
 * @param  list<array<string, mixed>>  $extra
 * @param  array<string, float|int>  $margins
 */
function freeRenderLayout(array $extra = [], array $margins = ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10]): DocumentLayout
{
    $box = fn (string $id, string $type, $x, $y, $w, $h, array $more = [], array $style = []): array => ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style] + $more;

    return DocumentLayout::factory()->make([
        'base_style' => LayoutStyle::Free,
        'free_design' => [
            'version' => 1,
            'margins' => $margins,
            'elements' => [
                $box('number', 'field', 10, 20, 90, 8, ['field' => 'document_number']),
                $box('lines', 'table', 10, 100, 190, 60, ['line_numbers' => true], ['size' => 9]),
                $box('total', 'totals', 110, 170, 90, 12, [], ['size' => 12, 'bold' => true, 'align' => 'right']),
                $box('mentions', 'field', 10, 190, 190, 25, ['field' => 'legal_mentions'], ['size' => 8]),
                ...$extra,
            ],
        ],
    ]);
}

/**
 * @param  array<string, mixed>  $more
 * @param  array<string, mixed>  $style
 * @return array<string, mixed>
 */
function freeRenderElement(string $id, string $type, float $x, float $y, float $w, float $h, array $more = [], array $style = []): array
{
    return ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style] + $more;
}

function freeRenderQuote(int $lines = 1): SalesDocument
{
    $quote = SalesDocument::factory()->create(['subject' => 'Audit annuel']);

    for ($i = 1; $i <= $lines; $i++) {
        SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id, 'description' => "Diagnostic {$i}", 'position' => $i]);
    }

    return $quote->fresh();
}

function freeRenderInvoice(int $lines = 1): Invoice
{
    $invoice = Invoice::factory()->create(['subject' => 'Audit annuel']);

    for ($i = 1; $i <= $lines; $i++) {
        InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'description' => "Diagnostic {$i}", 'position' => $i]);
    }

    return $invoice->fresh();
}

/** The inline style of the element with this id, as an array. */
function freeRenderStyle(string $html, string $id): array
{
    expect(preg_match('/<div id="el-'.preg_quote($id, '/').'"[^>]*style="([^"]*)"/', $html, $match))->toBe(1, "element {$id} missing");
    $style = [];

    foreach (array_filter(array_map('trim', explode(';', $match[1]))) as $declaration) {
        [$name, $value] = array_map('trim', explode(':', $declaration, 2));
        $style[$name] = $value;
    }

    return $style;
}

function freeRenderPages(string $pdf): int
{
    return preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
}

it('places elements from the top left of the content area, not of the sheet', function () {
    $layout = freeRenderLayout([freeRenderElement('title', 'text', 30, 50, 80, 10, ['text' => 'Hello'])], ['top' => 12, 'right' => 10, 'bottom' => 10, 'left' => 15]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);
    $style = freeRenderStyle($html, 'title');

    expect($style['position'])->toBe('absolute')
        ->and($style['left'])->toBe('15mm')
        ->and($style['top'])->toBe('38mm')
        ->and($style['width'])->toBe('80mm')
        ->and($style['height'])->toBe('10mm')
        ->and($html)->toContain('margin: 12mm 10mm 10mm 15mm');
});

it('never resets the margin of the html element', function () {
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), freeRenderLayout());

    expect($html)->not->toMatch('/html\s*(,[^{]*)?\{[^}]*margin/')->toMatch('/body\s*\{[^}]*margin:\s*0/');
});

it('prints typed text escaped, keeping its line breaks', function () {
    $layout = freeRenderLayout([freeRenderElement('note', 'text', 10, 40, 100, 20, ['text' => "<b>Bold</b> & \"q\"\nsecond"])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect($html)->toContain('&lt;b&gt;Bold&lt;/b&gt; &amp; &quot;q&quot;')->not->toContain('<b>Bold')
        ->and(freeRenderStyle($html, 'note')['white-space'])->toBe('pre-line');
});

it('prints the data of a quote in bound fields', function () {
    $layout = freeRenderLayout([
        freeRenderElement('client', 'field', 10, 40, 90, 6, ['field' => 'client_name']),
        freeRenderElement('subject', 'field', 10, 50, 90, 6, ['field' => 'document_subject']),
        freeRenderElement('issuer', 'field', 10, 60, 90, 6, ['field' => 'issuer_name']),
        freeRenderElement('type', 'field', 10, 70, 90, 6, ['field' => 'document_type']),
    ]);
    $quote = freeRenderQuote();
    $html = app(SalesDocumentPdf::class)->html($quote, $layout);

    expect($html)->toContain(e($quote->company->legal_name))
        ->toContain('Audit annuel')
        ->toContain('Karim BENALI')
        ->toContain('Diagnostic 1')
        ->toContain('TVA non applicable')
        ->toContain('el-number');
});

it('prints the data of an invoice and of a credit note', function () {
    $invoice = freeRenderInvoice();
    $creditNote = CreditNote::factory()->create();
    $layout = freeRenderLayout([
        freeRenderElement('client', 'field', 10, 40, 90, 6, ['field' => 'client_name']),
        freeRenderElement('bank', 'field', 10, 50, 90, 6, ['field' => 'payment_bank']),
        freeRenderElement('scope', 'field', 10, 60, 90, 6, ['field' => 'credit_scope']),
        freeRenderElement('reason', 'field', 10, 70, 90, 6, ['field' => 'credit_reason']),
    ]);
    $invoiceHtml = app(InvoicePdf::class)->html($invoice, $layout);
    $creditHtml = app(InvoicePdf::class)->creditNoteHtml($creditNote, $layout);

    expect($invoiceHtml)->toContain((string) $invoice->number)->toContain('00100123000012345678')
        ->and($creditHtml)->toContain((string) $creditNote->number)->toContain((string) $creditNote->reason);
});

it('prints nothing for a field the document does not have', function () {
    $layout = freeRenderLayout([freeRenderElement('scope', 'field', 10, 40, 90, 6, ['field' => 'credit_scope'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'scope'))->toHaveKey('position')
        ->and($html)->not->toContain('credit_note');
});

it('prints one line per piece of contact information', function () {
    $layout = freeRenderLayout([freeRenderElement('contact', 'field', 10, 40, 90, 20, ['field' => 'issuer_contact'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect($html)->toContain('<div>12 rue des Lilas, Alger</div>')->toContain('<div>0555 12 34 56</div>');
});

it('converts the line pitch with the coefficient of the font', function () {
    $layout = freeRenderLayout([
        freeRenderElement('geist', 'text', 10, 40, 90, 10, ['text' => 'A'], ['font' => 'geist', 'size' => 10, 'line_height' => 1.2]),
        freeRenderElement('manrope', 'text', 10, 55, 90, 10, ['text' => 'B'], ['font' => 'manrope', 'size' => 10, 'line_height' => 1.2]),
    ]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'geist')['line-height'])->toBe(round(12 / FontMetrics::lineCoefficient(PdfFont::Geist), 2).'pt')
        ->and(freeRenderStyle($html, 'manrope')['line-height'])->toBe(round(12 / FontMetrics::lineCoefficient(PdfFont::Manrope), 2).'pt')
        ->and(freeRenderStyle($html, 'geist')['font-family'])->toBe('folio-geist')
        ->and($html)->toContain("font-family: 'folio-manrope'; font-weight: normal");
});

it('styles an element from closed values only', function () {
    $layout = freeRenderLayout([freeRenderElement('box', 'rectangle', 20, 40, 50, 20, [], [
        'fill' => 'accent', 'border_color' => '#112233', 'border_width' => 0.5,
    ])]);
    $style = freeRenderStyle(app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout), 'box');

    expect($style['background-color'])->toBe('#0f766e')
        ->and($style['border'])->toBe('0.5mm solid #112233')
        // The border is drawn outside the box in dompdf: the box shrinks so the outer size stays.
        ->and($style['width'])->toBe('49mm')
        ->and($style['height'])->toBe('19mm');
});

it('draws horizontal and vertical lines as borders', function () {
    $layout = freeRenderLayout([
        freeRenderElement('hrule', 'line', 10, 40, 100, 0, [], ['border_color' => 'accent', 'border_width' => 0.4]),
        freeRenderElement('vrule', 'line', 120, 40, 0, 30, [], ['border_color' => '#000000', 'border_width' => 0.2]),
    ]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'hrule')['border-top'])->toBe('0.4mm solid #0f766e')
        ->and(freeRenderStyle($html, 'hrule')['width'])->toBe('100mm')
        ->and(freeRenderStyle($html, 'vrule')['border-left'])->toBe('0.2mm solid #000000')
        ->and(freeRenderStyle($html, 'vrule')['height'])->toBe('30mm');
});

it('prints no logo when the identity has none', function () {
    $layout = freeRenderLayout([freeRenderElement('logo', 'logo', 10, 40, 40, 20)]);

    expect(app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout))->not->toContain('<img');
});

it('repeats what sits in the margins on every page and keeps the rest in flow', function () {
    $layout = freeRenderLayout([
        freeRenderElement('head', 'text', 10, 2, 100, 6, ['text' => 'Header']),
        freeRenderElement('foot', 'text', 10, 290, 100, 6, ['text' => 'Footer']),
        freeRenderElement('above', 'text', 10, 40, 100, 6, ['text' => 'Above the table']),
        freeRenderElement('beside', 'text', 10, 175, 80, 6, ['text' => 'Below the table']),
    ]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'head'))->toMatchArray(['position' => 'fixed', 'top' => '-8mm'])
        ->and(freeRenderStyle($html, 'foot'))->toMatchArray(['position' => 'fixed', 'top' => '280mm'])
        ->and(freeRenderStyle($html, 'above'))->toMatchArray(['position' => 'absolute', 'top' => '30mm'])
        // Below the top of the table: a block that follows the last line, in flow.
        ->and(freeRenderStyle($html, 'beside')['position'])->toBe('absolute')
        ->and(strpos($html, 'el-beside'))->toBeGreaterThan(strpos($html, 'id="el-lines"'))
        ->and(strpos($html, 'el-above'))->toBeLessThan(strpos($html, 'id="el-lines"'));
});

it('keeps the gap between the table and the blocks that follow it', function () {
    $layout = freeRenderLayout();
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    // Table at y 100, 60 mm high, top margin 10: starts 90 mm into the content, at least 60 mm high.
    expect($html)->toMatch('/id="el-lines"[^>]*style="[^"]*margin-top:\s*90mm/')
        ->toMatch('/id="el-lines"[^>]*style="[^"]*min-height:\s*60mm/');
    // First band (the total at y 170) starts 10 mm after the nominal bottom of the table (160).
    expect($html)->toMatch('/class="band"[^>]*style="[^"]*margin-top:\s*10mm/');
});

it('puts blocks that share a vertical range in the same band', function () {
    $layout = freeRenderLayout([freeRenderElement('terms', 'text', 10, 170, 90, 12, ['text' => 'Terms'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    // Terms (left) and total (right) overlap vertically: one band, positioned inside it.
    expect(preg_match_all('/class="band"/', $html))->toBe(2)
        ->and(freeRenderStyle($html, 'terms')['left'])->toBe('0mm')
        ->and(freeRenderStyle($html, 'terms')['top'])->toBe('0mm')
        ->and(freeRenderStyle($html, 'total')['left'])->toBe('100mm');
});

it('prints the total and the legal mentions of a document', function () {
    $quote = freeRenderQuote();
    $html = app(SalesDocumentPdf::class)->html($quote, freeRenderLayout());

    expect($html)->toContain('DA')->toContain('TVA non applicable');
});

it('shows the draft watermark on a draft', function () {
    $draft = SalesDocument::factory()->create(['number' => null]);
    SalesDocumentLine::factory()->create(['sales_document_id' => $draft->id]);

    expect(app(SalesDocumentPdf::class)->html($draft->fresh(), freeRenderLayout()))->toContain('class="draft"');
});

it('falls back to the Default look when the stored design is corrupted', function () {
    $layout = DocumentLayout::factory()->free()->create();
    DB::table('document_layouts')->where('id', $layout->id)->update(['free_design' => '{"version":99}']);
    $quote = freeRenderQuote();
    $pdf = app(SalesDocumentPdf::class);

    expect($pdf->html($quote, $layout->fresh()))->toBe($pdf->html($quote, DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed])));
});

it('renders a PDF of every document with every starting point', function (string $starter, string $locale) {
    app()->setLocale($locale);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Free, 'free_design' => FreeStarters::get($starter)->toArray()]);
    $sales = app(SalesDocumentPdf::class);
    $invoices = app(InvoicePdf::class);

    expect($sales->render(freeRenderQuote(), $layout))->toStartWith('%PDF-')
        ->and($invoices->render(freeRenderInvoice(), $layout))->toStartWith('%PDF-')
        ->and($invoices->renderCreditNote(CreditNote::factory()->create(), $layout))->toStartWith('%PDF-');
})->with(['blank', 'letter', 'banner'])->with(['fr', 'en']);

it('carries a long table over several pages', function () {
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Free, 'free_design' => FreeStarters::letter()->toArray()]);

    $short = app(InvoicePdf::class)->render(freeRenderInvoice(2), $layout);
    $long = app(InvoicePdf::class)->render(freeRenderInvoice(60), $layout);

    expect(freeRenderPages($short))->toBe(1)
        ->and(freeRenderPages($long))->toBeGreaterThanOrEqual(3);
});

it('uses the layout of the document by default', function () {
    $layout = DocumentLayout::factory()->free()->create();
    $layout->makeDefaultFor(LayoutDocumentType::Quote);

    expect(app(SalesDocumentPdf::class)->html(freeRenderQuote()))->toContain('el-number');
});

it('draws with a bundled font when the owner chose none, and embeds it once', function () {
    $layout = freeRenderLayout([freeRenderElement('note', 'text', 10, 40, 90, 10, ['text' => 'A'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'note')['font-family'])->toBe('folio-geist')
        ->and(substr_count($html, "font-family: 'folio-geist'; font-weight: normal; font-style: normal"))->toBe(1);
});

it('draws with the body font of the settings and leaves its embedding to the document', function () {
    $settings = app(DocumentSettings::class);
    $settings->pdf_body_font = 'manrope';
    $settings->save();
    $layout = freeRenderLayout([freeRenderElement('note', 'text', 10, 40, 90, 10, ['text' => 'A'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    expect(freeRenderStyle($html, 'note')['font-family'])->toBe('folio-manrope')
        ->and(freeRenderStyle($html, 'note')['line-height'])->toBe(round(10 * 1.2 / FontMetrics::lineCoefficient(PdfFont::Manrope), 2).'pt')
        // The renderer adds the faces of the fonts the document does not declare itself.
        ->and($html)->not->toContain("font-family: 'folio-manrope'; font-weight: normal");
});

it('prints the logo of the identity inside its box', function () {
    Storage::fake('local');
    $image = imagecreatetruecolor(30, 12);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put('logo.png', (string) ob_get_clean());
    $identity = app(IdentitySettings::class);
    $identity->logo_path = 'logo.png';
    $identity->save();

    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), freeRenderLayout([freeRenderElement('logo', 'logo', 10, 40, 40, 20)]));

    expect($html)->toContain('<img src="data:image/png;base64,')->toContain('max-width: 40mm; max-height: 20mm;');
});

it('never cuts off the number, the totals or the legal mentions', function () {
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), freeRenderLayout([freeRenderElement('note', 'text', 10, 40, 40, 6, ['text' => 'Free text'])]));

    expect(freeRenderStyle($html, 'number')['overflow'])->toBe('visible')
        ->and(freeRenderStyle($html, 'total')['overflow'])->toBe('visible')
        ->and(freeRenderStyle($html, 'mentions')['overflow'])->toBe('visible')
        ->and(freeRenderStyle($html, 'note'))->not->toHaveKey('overflow');
});

it('leaves out a band that prints nothing so it cannot push an empty page', function () {
    $layout = freeRenderLayout([freeRenderElement('reason', 'field', 10, 230, 120, 18, ['field' => 'credit_reason'])]);
    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout);

    // A quote has no credit note reason: the field is empty.
    expect($html)->not->toContain('id="el-reason"')->toContain('id="el-mentions"');
});

it('keeps a band that only draws a fill or a border', function () {
    $layout = freeRenderLayout([freeRenderElement('box', 'rectangle', 10, 230, 120, 18, [], ['fill' => '#eeeeee'])]);

    expect(app(SalesDocumentPdf::class)->html(freeRenderQuote(), $layout))->toContain('id="el-box"');
});

it('prints the stamp of the identity inside its box, once placed where the design says', function () {
    Storage::fake('local');
    $image = imagecreatetruecolor(30, 12);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put('branding/stamp.png', (string) ob_get_clean());
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/stamp.png';
    $identity->save();

    $html = app(SalesDocumentPdf::class)->html(freeRenderQuote(), freeRenderLayout([freeRenderElement('seal', 'stamp', 120, 200, 50, 30)]));

    expect($html)->toContain('<img src="data:image/png;base64,')->toContain('max-width: 50mm; max-height: 30mm;');
});

it('prints nothing for a stamp element when the identity has no stamp image', function () {
    Storage::fake('local');

    expect(app(SalesDocumentPdf::class)->html(freeRenderQuote(), freeRenderLayout([freeRenderElement('seal', 'stamp', 120, 200, 50, 30)])))->not->toContain('<img');
});

it('offers the stamp element in the editor in both languages', function (string $locale, string $label) {
    app()->setLocale($locale);

    expect(__('layouts.free.editor.types.stamp'))->toBe($label)
        ->and(__('layouts.free.editor.js.add_stamp'))->toBe($label);
})->with([['fr', 'Cachet / signature'], ['en', 'Stamp / signature']]);
