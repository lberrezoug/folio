<?php

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Settings\DocumentSettings;

it('words the default payment term of a quote without repeating the transfer', function () {
    $settings = app(DocumentSettings::class);
    $settings->payment_term_days = 30;
    $settings->save();

    $lines = explode("\n", SalesDocument::defaultPaymentTerms(app(DocumentSettings::class)));

    expect($lines[1])->toBe('Paiement à 30 jours')
        ->and(implode("\n", $lines))->not->toContain('par virement');
});

it('says "bank transfer" on the line that names the way of payment', function (string $locale, string $line) {
    app()->setLocale($locale);

    expect(__('client_documents.sales.pay_by_transfer'))->toBe($line);
})->with([['fr', 'Règlement par virement bancaire'], ['en', 'Payment by bank transfer']]);

it('words the sample of the layout preview the same way', function (string $locale, string $term) {
    app()->setLocale($locale);

    expect(__('layouts.sample.payment_terms'))->toBe($term);
})->with([['fr', 'Paiement à 30 jours'], ['en', 'Payment within 30 days']]);

it('prints each line of the payment terms as typed, without adding a bullet', function () {
    $quote = SalesDocument::factory()->create(['payment_terms' => "Paiement à 30 jours\n- Pénalité de retard\n• Escompte : néant"]);
    SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id]);
    $invoice = Invoice::factory()->create(['payment_terms' => "Paiement à 30 jours\n- Pénalité de retard"]);
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);

    foreach ([app(SalesDocumentPdf::class)->html($quote->fresh()), app(InvoicePdf::class)->html($invoice->fresh())] as $html) {
        expect($html)->toContain('<div class="term">Paiement à 30 jours</div>')
            ->toContain('<div class="term">- Pénalité de retard</div>')
            ->not->toContain('<li>')
            ->not->toContain('<ul>');
    }

    expect(app(SalesDocumentPdf::class)->html($quote->fresh()))->toContain('<div class="term">• Escompte : néant</div>');
});
