<?php

use App\Enums\PdfFont;
use App\Pdf\FontMetrics;

/*
 * Line pitch coefficient dompdf applies to a font: 1.1 x (ascent + descent) / unitsPerEm,
 * read from the hhea table of the file. The values below were measured on the real PDF
 * output in the technical trial (T5); a font added to PdfFont must be added here too.
 */
it('computes the dompdf line coefficient of every bundled font from its file', function (PdfFont $font, float $expected) {
    expect(FontMetrics::lineCoefficient($font))->toEqualWithDelta($expected, 0.01);
})->with([
    'geist' => [PdfFont::Geist, 1.43],
    'manrope' => [PdfFont::Manrope, 1.50],
    'onest' => [PdfFont::Onest, 1.40],
    'ibm plex sans' => [PdfFont::IbmPlexSans, 1.43],
    'inter' => [PdfFont::Inter, 1.33],
    'spectral' => [PdfFont::Spectral, 1.67],
]);

it('knows a coefficient for every font of the enum', function () {
    foreach (PdfFont::cases() as $font) {
        expect(FontMetrics::lineCoefficient($font))->toBeGreaterThan(1.0)->toBeLessThan(2.0);
    }
});
