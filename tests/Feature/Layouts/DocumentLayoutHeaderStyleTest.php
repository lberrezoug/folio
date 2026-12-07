<?php

use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Pdf\InvoicePdf;
use App\Settings\IdentitySettings;
use App\Support\Layouts\LayoutOptions;

beforeEach(function () {
    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->nif = '000016000123456';
    $identity->save();
});

function headerStyleHtml(string $style, array $options = []): string
{
    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);

    return app(InvoicePdf::class)->html($invoice->fresh(), DocumentLayout::factory()->make(['base_style' => LayoutStyle::from($style), 'options' => $options]));
}

it('pulls the Default header into the top margin of the first page, logo and identity aligned at the top', function (string $margins, string $pull) {
    $html = headerStyleHtml('detailed', ['margins' => $margins]);

    expect($html)->toContain('.header { margin-top: -'.$pull.'mm; }')
        ->and($html)->toContain('.header td { text-align: right; border-bottom')
        ->and($html)->not->toContain('vertical-align: middle; border-bottom')
        ->and($html)->toContain('.header .identity { width: 50%; }');
})->with([['normal', '10'], ['narrow', '4'], ['wide', '16']]);

it('lets the logo be centred on the identity block instead of aligned at the top', function (string $style) {
    expect(headerStyleHtml($style, ['logo_vertical' => 'middle']))->toContain('.header td { vertical-align: middle; }')
        ->and(headerStyleHtml($style))->not->toContain('.header td { vertical-align: middle; }');
})->with(['detailed', 'classic']);

it('reduces the text size and the line spacing of the identity block', function (string $size, string $name, string $spacing, string $height) {
    $html = headerStyleHtml('detailed', ['identity_size' => $size, 'identity_spacing' => $spacing]);

    expect($html)->toContain('.header .identity { font-size: '.($size === 'small' ? '90%' : '80%').'; }')
        ->and($html)->toContain('.header .identity-name { font-size: '.$name.'pt; }')
        ->and($html)->toContain('.header .identity div { line-height: '.$height.'; }');
})->with([['small', '10.5', 'compact', '1.25'], ['smaller', '9.5', 'tight', '1.05']]);

it('reduces the identity block by default, and leaves it alone when the normal size and spacing are chosen', function () {
    expect(headerStyleHtml('detailed'))->toContain('.header .identity { font-size: 90%; }')
        ->toContain('.header .identity-name { font-size: 10.5pt; }')
        ->toContain('.header .identity div { line-height: 1.05; }');

    $html = headerStyleHtml('classic', ['identity_size' => 'normal', 'identity_spacing' => 'normal']);

    expect($html)->not->toContain('.header .identity { font-size')
        ->and($html)->not->toContain('.header .identity div { line-height')
        ->and($html)->not->toContain('.header .identity-name { font-size');
});

it('falls back to the reduced identity size, the tight spacing and the top logo for unknown values', function () {
    $options = LayoutOptions::fromArray(['identity_size' => 'huge', 'identity_spacing' => 'x', 'logo_vertical' => 'bottom']);

    expect($options->identitySize)->toBe('small')->and($options->identitySpacing)->toBe('tight')->and($options->logoVertical)->toBe('top');
});

it('leaves the header of the variants where it was', function (string $style) {
    expect(headerStyleHtml($style))->not->toContain('.header { margin-top: -')
        ->and(headerStyleHtml($style))->not->toContain('.header td { text-align: right; vertical-align: middle;');
})->with(['classic', 'modern', 'minimal']);

it('prints the header once, at the top of the first page only', function () {
    $html = headerStyleHtml('detailed');

    expect(substr_count($html, 'class="header"'))->toBe(1)
        ->and($html)->not->toContain('.header { position');
});

it('still renders a PDF with the Default header', function (string $margins) {
    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed, 'options' => ['margins' => $margins]]);

    expect(app(InvoicePdf::class)->render($invoice->fresh(), $layout))->toStartWith('%PDF-');
})->with(['normal', 'narrow', 'wide']);
