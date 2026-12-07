<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Models\DocumentLayout;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use App\Pdf\SalesDocumentPdf;
use App\Settings\IdentitySettings;
use App\Support\Layouts\LayoutOptions;
use App\Support\Layouts\SampleDocument;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** HTML of a sample document under the given page options. */
function pageHtml(array $options = [], string $style = 'classic', string $type = 'invoice'): string
{
    $layout = new DocumentLayout(['base_style' => LayoutStyle::from($style), 'options' => $options]);

    return app(SampleDocument::class)->html(LayoutDocumentType::from($type), 'fr', $layout);
}

function pageIdentity(): void
{
    $identity = app(IdentitySettings::class);
    $identity->address = '1 rue du Test, Alger';
    $identity->phone = '0550 00 00 00';
    $identity->email = 'contact@example.com';
    $identity->website = 'example.com';
    $identity->ae_card_number = '123456';
    $identity->nif = '111111111111111';
    $identity->bank_name = 'Banque Test';
    $identity->rib = '00000000000000000000';
    $identity->save();
}

it('keeps valid page options and rejects the others', function () {
    $valid = ['text_size' => 'small', 'margins' => 'wide', 'spacing' => 'compact', 'description_width' => 'medium', 'dates_table' => 'no'];

    expect(array_intersect_key(LayoutOptions::fromArray($valid)->toArray(), $valid))->toEqual($valid)
        ->and(LayoutOptions::fromArray([
            'text_size' => '20pt', 'margins' => '0; } body {', 'spacing' => ['airy'], 'description_width' => 90, 'dates_table' => 'maybe',
        ]))->toEqual(new LayoutOptions);
});

it('adds no page rule by default', function () {
    expect(substr_count(pageHtml(), '@page'))->toBe(1)
        ->and(pageHtml())->not->toContain('.lines .description { width')->toContain('font-size: 9.5pt');
});

it('scales the text, headings and total together', function (string $size, string $body, string $heading) {
    expect(pageHtml(['text_size' => $size]))->toContain("body { font-size: {$body}pt; }")
        ->toContain(".heading { font-size: {$heading}pt; }");
})->with([['small', '8.5', '11.6'], ['large', '10.5', '14.4']]);

it('scales the larger heading of the modern style', function () {
    expect(pageHtml(['text_size' => 'large'], 'modern'))->toContain('.heading { font-size: 21pt; }');
});

it('keeps the subtitle of a credit note at the size of the text', function (string $style, array $options, string $size) {
    expect(pageHtml($options, $style, 'credit_note'))->toContain(".heading div { font-size: {$size}pt; font-weight: normal; }");
})->with(['classic', 'modern', 'minimal'])->with([[[], '9.5'], [['text_size' => 'large'], '10.5'], [['text_size' => 'small'], '8.5']]);

it('colors the total of the modern style around the amount only', function () {
    $beside = pageHtml(['words_position' => 'beside'], 'modern');

    expect($beside)->toContain('<div class="amount">NET')
        ->toContain('.summary .total { background: none; padding: 0; }')
        ->toMatch('#\.summary \.amount \{ background: \#[0-9a-fA-F]{6}; padding: 2mm; \}#');
});

it('changes the page margins and leaves room for the footer', function (string $margins, string $rule) {
    expect(pageHtml(['margins' => $margins]))->toContain("@page { margin: {$rule}; }");
})->with([['narrow', '12mm 10mm 17mm 10mm'], ['wide', '24mm 22mm 24mm 22mm']]);

it('tightens or loosens the space between blocks', function (string $spacing, string $padding) {
    expect(pageHtml(['spacing' => $spacing]))->toContain(".lines th, .lines td { padding: {$padding} 2mm; }");
})->with([['compact', '1mm'], ['airy', '3mm']]);

it('sets the width of the description column', function (string $width, string $percent, string $type) {
    expect(pageHtml(['description_width' => $width], 'classic', $type))->toContain(".lines .description { width: {$percent}%; }");
})->with([['narrow', '40'], ['medium', '50'], ['wide', '60']])->with(['quote', 'invoice', 'credit_note']);

it('keeps the line breaks of a description in every style', function (string $style) {
    $document = SalesDocument::factory()->create();
    SalesDocumentLine::factory()->for($document, 'document')->create(['description' => "First <b>line</b>\nSecond line"]);

    $html = app(SalesDocumentPdf::class)->html($document, new DocumentLayout(['base_style' => LayoutStyle::from($style)]));

    expect($html)->toContain('.lines .description { white-space: pre-line; }')
        ->toContain("<td class=\"description\">First &lt;b&gt;line&lt;/b&gt;\nSecond line</td>");
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('keeps the line breaks without any layout', function () {
    $document = SalesDocument::factory()->create();

    expect(app(SalesDocumentPdf::class)->html($document))->toContain('.lines .description { white-space: pre-line; }');
});

it('prints one piece of information per line in the detailed style', function (string $type) {
    pageIdentity();
    $detailed = pageHtml([], 'detailed', $type);

    foreach (['1 rue du Test, Alger', '0550 00 00 00', 'contact@example.com', 'example.com', 'NIF 111111111111111', 'NIF 000000000000000', 'RC 00B0000000'] as $information) {
        expect($detailed)->toContain(">{$information}</div>");
    }

    expect(pageHtml([], 'classic', $type))->toContain('1 rue du Test, Alger · 0550 00 00 00 · contact@example.com · example.com')
        ->toContain('NIF 000000000000000 · RC 00B0000000');
})->with(['quote', 'proforma', 'invoice', 'credit_note']);

it('prints the bank details one per line in the detailed style', function (string $type) {
    pageIdentity();

    expect(pageHtml([], 'detailed', $type))->toContain('>Banque : Banque Test</div>')->toContain('>RIB : 00000000000000000000</div>')
        ->and(pageHtml([], 'classic', $type))->toContain('Banque : Banque Test · RIB : 00000000000000000000');
})->with(['quote', 'proforma', 'invoice']);

it('sets the dates as a table by default in the detailed style only', function () {
    expect(pageHtml([], 'detailed'))->toContain('<table class="meta">')
        ->and(pageHtml(['dates_table' => 'no'], 'detailed'))->not->toContain('<table class="meta">')
        ->and(pageHtml())->not->toContain('<table class="meta">');
});

it('renders the page options as a PDF', function (string $style) {
    $layout = new DocumentLayout(['base_style' => LayoutStyle::from($style), 'options' => [
        'text_size' => 'large', 'margins' => 'wide', 'spacing' => 'airy', 'description_width' => 'wide',
    ]]);

    foreach (LayoutDocumentType::cases() as $type) {
        expect(app(SampleDocument::class)->pdf($type, 'fr', $layout))->toStartWith('%PDF-');
    }
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('saves the page options from the editor', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $options = ['text_size' => 'large', 'margins' => 'narrow', 'spacing' => 'airy', 'description_width' => 'narrow', 'dates_table' => 'no'];

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Page', 'options' => $options])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(array_intersect_key(DocumentLayout::query()->sole()->layoutOptions()->toArray(), $options))->toEqual($options);
});

it('leaves room for a long title between the rules of the detailed style', function () {
    expect(pageHtml([], 'detailed'))->toContain('.title .rule { width: 12%; }');
});

it('names the currency on the total only, not in the column headers', function (string $locale) {
    foreach (LayoutDocumentType::cases() as $type) {
        $html = app(SampleDocument::class)->html($type, $locale, new DocumentLayout(['base_style' => LayoutStyle::Classic]));

        expect($html)->not->toContain('(DA)')->not->toContain('(DZD)')
            ->toMatch('#<div class="total">[^<]*285.000,00 DA</div>#u');
    }
})->with(['fr', 'en']);

it('keeps a gap between the dates and the client block of the detailed style', function (array $options, string $padding) {
    expect(pageHtml($options, 'detailed'))->toContain(".parties .dates { padding: {$padding}; }");
})->with([
    'client on the left' => [[], '0 0 0 4mm'],
    'client on the right' => [['client_position' => 'right', 'dates_align' => 'right'], '0 4mm 0 0'],
]);

it('never breaks a page inside a closing block', function (string $style) {
    expect(pageHtml([], $style, 'quote'))->toContain('.summary, .mentions, .terms, .signature { page-break-inside: avoid; }');
})->with(['classic', 'modern', 'minimal', 'detailed']);
