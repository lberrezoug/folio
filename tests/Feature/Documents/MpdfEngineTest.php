<?php

use App\Documents\Pdf\MpdfEngine;
use App\Documents\Pdf\PdfDocument;
use App\Documents\Pdf\PdfEngine;
use App\Enums\DocumentTheme;

function enginePdfDocument(string $coverBackground = '#14213D'): PdfDocument
{
    return new PdfDocument(
        title: 'Proposition de test',
        css: 'body { font-family: body; font-size: 10pt; } h1 { font-family: display; }',
        coverHtml: '<h1>Couverture — façade, œuvre, déjà</h1>',
        bodyHtml: '<h1>Première page</h1><pagebreak /><p>Deuxième page</p><pagebreak /><p>Troisième page</p>',
        headerHtml: '<div>En-tête</div>',
        footerHtml: '<div>page {PAGENO} / {nbpg}</div>',
        coverBackground: $coverBackground,
        fonts: DocumentTheme::Cabinet->fonts(),
    );
}

it('renders a PDF with a cover and the inner pages', function () {
    $result = app(PdfEngine::class)->render(enginePdfDocument());

    expect(str_starts_with($result->bytes, '%PDF'))->toBeTrue()
        ->and($result->pageCount)->toBe(4)
        ->and($result->engine)->toBe('mpdf');
});

it('embeds the theme fonts', function () {
    $result = app(PdfEngine::class)->render(enginePdfDocument());

    expect($result->bytes)->toContain('Spectral')
        ->and($result->bytes)->toContain('IBMPlexSans');
});

it('uses mPDF by default', function () {
    expect(app(PdfEngine::class))->toBeInstanceOf(MpdfEngine::class);
});

it('refuses an invalid cover color', function () {
    app(PdfEngine::class)->render(enginePdfDocument('red; } body { display: none'));
})->throws(InvalidArgumentException::class);

it('refuses an unknown driver', function () {
    config(['pdf.driver' => 'inconnu']);

    app(PdfEngine::class);
})->throws(InvalidArgumentException::class);

it('falls back to the system temporary folder when the configured folder is unusable', function () {
    // A file in place of the folder: impossible to create anything in it.
    $blocker = tempnam(sys_get_temp_dir(), 'folio-bloque');
    $engine = new MpdfEngine((string) config('pdf.fonts_path'), $blocker.'/mpdf');

    try {
        expect($engine->render(enginePdfDocument())->pageCount)->toBe(4);
    } finally {
        unlink($blocker);
    }
});

it('embeds the fonts of each theme, even rendered one after the other', function () {
    $engine = app(PdfEngine::class);
    $render = fn (DocumentTheme $theme) => $engine->render(new PdfDocument(
        title: 'Polices', css: 'body { font-family: body; } h1 { font-family: display; }',
        coverHtml: '', bodyHtml: '<h1>Titre</h1><p>Texte</p>', headerHtml: '', footerHtml: '',
        coverBackground: '#ffffff', fonts: $theme->fonts(),
    ))->bytes;

    $cabinet = $render(DocumentTheme::Cabinet);
    $technique = $render(DocumentTheme::Technique);
    $cabinetAgain = $render(DocumentTheme::Cabinet);

    expect($cabinet)->toContain('Spectral')->toContain('IBMPlexSans')->not->toContain('Inter')
        ->and($technique)->toContain('Inter')->not->toContain('Spectral')->not->toContain('IBMPlexSans')
        ->and($cabinetAgain)->toContain('Spectral')->not->toContain('Inter');
});
