<?php

use App\Enums\DocumentTheme;
use App\Enums\PdfFont;
use App\Filament\Pages\Settings\ManageDocuments;
use App\Models\Invoice;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Pdf\PdfTypography;
use App\Settings\DocumentSettings;
use FontLib\Font;
use Livewire\Livewire;

function pdfTypographyUse(?PdfFont $body, ?PdfFont $heading = null): void
{
    $settings = app(DocumentSettings::class);
    $settings->pdf_body_font = $body?->value;
    $settings->pdf_heading_font = $heading?->value;
    $settings->save();
}

/**
 * @return array<int, int>
 */
function pdfTypographyCharMap(string $file): array
{
    $font = Font::load(resource_path('fonts/'.$file));
    $font->parse();

    return $font->getUnicodeCharMap() ?? [];
}

it('knows exactly which bundled fonts lack the narrow no-break space', function () {
    $lacking = [];

    foreach (glob(resource_path('fonts/*.ttf')) ?: [] as $path) {
        if (! array_key_exists(0x202F, pdfTypographyCharMap(basename($path)))) {
            $lacking[] = basename($path);
        }
    }

    sort($lacking);

    expect($lacking)->toBe(PdfTypography::FILES_WITHOUT_NARROW_NO_BREAK_SPACE);
});

it('ships every file of every choosable font, with all French characters and the amount symbols', function () {
    $needed = 'aàâäbcçdeéèêëfghiîïjklmnoôöpqrstuùûüvwxyzAÀÂÄCÇEÉÈÊËIÎÏOÔÖUÙÛÜœŒ«»’–€%0123456789'."\u{00A0}";

    foreach (PdfFont::cases() as $font) {
        foreach ($font->files() as $file) {
            expect(file_exists(resource_path('fonts/'.$file)))->toBeTrue();
            $map = pdfTypographyCharMap($file);

            foreach (mb_str_split($needed) as $char) {
                expect(array_key_exists(mb_ord($char), $map))->toBeTrue("{$file} lacks {$char}");
            }
        }
    }
});

it('leaves dompdf documents untouched when no font is chosen', function () {
    $html = "<html><head><style>body{}</style></head><body>550\u{202F}000 DA</body></html>";

    expect(app(PdfTypography::class)->forDompdf($html))->toBe($html);
});

it('only adds the font rules and replaces the narrow space when the font lacks it', function () {
    pdfTypographyUse(PdfFont::Geist);
    $html = "<html><head><style>body{}</style></head><body><p>Total : 550\u{202F}000,00 DA</p></body></html>";

    $result = app(PdfTypography::class)->forDompdf($html);

    expect($result)->toContain("font-family: 'folio-geist'")
        ->toContain('data:font/ttf;base64,')
        ->not->toContain("\u{202F}")
        ->and(str_replace("\u{00A0}", "\u{202F}", preg_replace('#<style>@font-face.*?</style></head>#s', '</head>', $result)))->toBe($html);
});

it('keeps the narrow space with a font that has it', function () {
    pdfTypographyUse(PdfFont::Onest);

    expect(app(PdfTypography::class)->forDompdf("<p>550\u{202F}000 DA</p>"))->toContain("550\u{202F}000");
});

it('replaces the text and heading fonts of the document theme for mPDF', function () {
    pdfTypographyUse(PdfFont::Manrope, PdfFont::Geist);

    $fonts = app(PdfTypography::class)->mpdfFonts(DocumentTheme::Cabinet);

    expect($fonts['body'])->toBe(PdfFont::Manrope->files())
        ->and($fonts['display'])->toBe(PdfFont::Geist->files())
        ->and($fonts['mono'])->toBe(DocumentTheme::Cabinet->fonts()['mono']);

    pdfTypographyUse(null);

    expect(app(PdfTypography::class)->mpdfFonts(DocumentTheme::Cabinet))->toBe(DocumentTheme::Cabinet->fonts());
});

it('renders an issued invoice in every choosable font, embedding that font', function (PdfFont $font) {
    pdfTypographyUse($font);
    $invoice = Invoice::factory()->issued()->create(['total' => '1234567.89']);

    $pdf = app(InvoicePdf::class)->render($invoice->fresh());
    $postscriptName = Font::load(resource_path('fonts/'.$font->files()['R']));
    $postscriptName->parse();

    expect($pdf)->toStartWith('%PDF-')
        ->toContain((string) $postscriptName->getFontPostscriptName())
        ->not->toContain('DejaVuSans');
})->with(PdfFont::cases());

it('lets the owner choose the PDF fonts and refuses unknown values', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageDocuments::class)
        ->fillForm(['pdf_body_font' => 'geist', 'pdf_heading_font' => 'spectral'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(DocumentSettings::class)->pdf_body_font)->toBe('geist')
        ->and(app(DocumentSettings::class)->pdf_heading_font)->toBe('spectral');

    Livewire::test(ManageDocuments::class)
        ->fillForm(['pdf_body_font' => "x'); } body { color: red"])
        ->call('save')
        ->assertHasFormErrors(['pdf_body_font']);

    Livewire::test(ManageDocuments::class)
        ->fillForm(['pdf_body_font' => null, 'pdf_heading_font' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(DocumentSettings::class)->pdf_body_font)->toBeNull();
});

it('falls back to the theme fonts when a stored value is unknown', function () {
    $settings = app(DocumentSettings::class);
    $settings->pdf_body_font = 'removed';
    $settings->save();

    expect(app(PdfTypography::class)->bodyFont())->toBeNull();
});
