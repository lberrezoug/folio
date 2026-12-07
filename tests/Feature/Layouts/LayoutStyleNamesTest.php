<?php

use App\Enums\LayoutStyle;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use Filament\Facades\Filament;
use Livewire\Livewire;

function styleNamesQuote(): SalesDocument
{
    $quote = SalesDocument::factory()->create(['subject' => 'Audit annuel']);
    SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id, 'description' => 'Diagnostic']);

    return $quote->fresh();
}

function styleNamesInvoice(): Invoice
{
    $invoice = Invoice::factory()->create(['subject' => 'Audit annuel']);
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'description' => 'Diagnostic']);

    return $invoice->fresh();
}

it('names the styles Default, Variant 1 to 3 and Free', function (string $locale, array $expected) {
    app()->setLocale($locale);

    foreach ($expected as $style => $label) {
        expect(LayoutStyle::from($style)->getLabel())->toBe($label);
    }
})->with([
    'fr' => ['fr', ['detailed' => 'Par défaut', 'classic' => 'Variante 1', 'modern' => 'Variante 2', 'minimal' => 'Variante 3', 'free' => 'Libre']],
    'en' => ['en', ['detailed' => 'Default', 'classic' => 'Variant 1', 'modern' => 'Variant 2', 'minimal' => 'Variant 3', 'free' => 'Free']],
]);

it('lists the Default style first and the Free one last', function () {
    expect(array_map(fn (LayoutStyle $style): string => $style->value, LayoutStyle::cases()))
        ->toBe(['detailed', 'classic', 'modern', 'minimal', 'free']);
});

it('prints a document with the Default style when no layout is chosen', function () {
    $quote = styleNamesQuote();
    $invoice = styleNamesInvoice();
    $default = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed]);
    $sales = app(SalesDocumentPdf::class);
    $invoices = app(InvoicePdf::class);

    expect($sales->html($quote))->toBe($sales->html($quote, $default))
        ->and($invoices->html($invoice))->toBe($invoices->html($invoice, $default))
        ->and($sales->html($quote))->not->toBe($sales->html($quote, DocumentLayout::factory()->make(['base_style' => LayoutStyle::Classic])));
});

it('proposes the Default style when a layout is created', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateDocumentLayout::class)->assertFormSet(['base_style' => 'detailed']);
});
