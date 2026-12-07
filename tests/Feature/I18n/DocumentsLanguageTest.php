<?php

use App\Mail\MissionUpdateMail;
use App\Mail\SalesDocumentMail;
use App\Models\SalesDocument;
use App\Pdf\SalesDocumentPdf;
use App\Support\Locales;

it('writes client documents in the documents language, whatever the interface language', function () {
    app()->setLocale('en');
    $html = app(SalesDocumentPdf::class)->html(SalesDocument::factory()->hasLines(1)->create());

    expect($html)->toContain('DEVIS N°')
        ->not->toContain('QUOTE No.')
        ->and(app()->getLocale())->toBe('en');
});

it('sends client e-mails in the documents language', function () {
    app()->setLocale('en');

    expect((new SalesDocumentMail(SalesDocument::factory()->create(), 'Objet', 'Corps'))->locale)->toBe(Locales::documents())
        ->and((new MissionUpdateMail('Objet', 'Corps'))->locale)->toBe(Locales::documents());
});

it('declares the documents language among the available ones', function () {
    expect(Locales::codes())->toContain(Locales::documents());
});
