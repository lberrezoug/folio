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
use App\Settings\IdentitySettings;
use App\Support\Layouts\LayoutOptions;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->activity = 'Organisation de seminaires';
    $identity->address = '12 rue Exemple, Alger';
    $identity->phone = '0550 00 00 00';
    $identity->email = 'contact@example.test';
    $identity->website = 'https://example.test';
    $identity->ae_card_number = 'AE-16-000123';
    $identity->nif = '000016000123456';
    $identity->save();
});

function headerInfoHtml(array $options, string $style = 'classic'): string
{
    $quote = SalesDocument::factory()->create(['subject' => 'Audit annuel']);
    SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id, 'description' => 'Diagnostic']);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::from($style), 'options' => $options]);

    return app(SalesDocumentPdf::class)->html($quote->fresh(), $layout);
}

it('prints every piece of identity information by default', function (string $style) {
    $html = headerInfoHtml([], $style);

    foreach (['Organisation de seminaires', '12 rue Exemple, Alger', '0550 00 00 00', 'contact@example.test', 'https://example.test', 'AE-16-000123', 'NIF 000016000123456'] as $text) {
        expect($html)->toContain($text);
    }
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('lets a layout leave out the optional identity information', function (string $option, string $text) {
    $html = headerInfoHtml([$option => false], 'detailed');

    expect($html)->not->toContain($text)
        ->and($html)->toContain('AE-16-000123')->toContain('NIF 000016000123456')->toContain('Karim BENALI');
})->with([
    ['show_activity', 'Organisation de seminaires'],
    ['show_address', '12 rue Exemple, Alger'],
    ['show_phone', '0550 00 00 00'],
    ['show_email', 'contact@example.test'],
    ['show_website', 'https://example.test'],
]);

it('never lets a layout hide the card number or the tax number', function () {
    $html = headerInfoHtml(['show_nif' => false, 'show_ae_card' => false, 'show_name' => false], 'classic');

    expect($html)->toContain('NIF 000016000123456')->toContain('AE-16-000123')->toContain('Karim BENALI');
});

it('prints a custom label before each value, and keeps the standard one when it is empty', function () {
    $html = headerInfoHtml([
        'label_ae_card' => 'Carte AE',
        'label_nif' => 'N° fiscal',
        'label_phone' => 'Tél.',
        'label_email' => 'E-mail :',
        'label_website' => 'Site web :',
    ], 'detailed');

    expect($html)->toContain('Carte AE AE-16-000123')
        ->toContain('N° fiscal 000016000123456')
        ->toContain('Tél. 0550 00 00 00')
        ->toContain('E-mail : contact@example.test')
        ->toContain('Site web : https://example.test')
        ->not->toContain('NIF 000016000123456');

    expect(headerInfoHtml(['label_nif' => '', 'label_ae_card' => '   '], 'detailed'))
        ->toContain('NIF 000016000123456')->toContain('Carte auto-entrepreneur n° AE-16-000123');
});

it('prints the labels of an invoice too, and escapes them', function () {
    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::Detailed, 'options' => ['label_nif' => '<b>NIF</b>']]);

    $html = app(InvoicePdf::class)->html($invoice->fresh(), $layout);

    expect($html)->toContain('&lt;b&gt;NIF&lt;/b&gt; 000016000123456')->not->toContain('<b>NIF</b>');
});

it('drops labels that are too long or hold control characters', function () {
    $options = LayoutOptions::fromArray([
        'label_nif' => str_repeat('a', 41),
        'label_ae_card' => "Carte\nAE",
        'label_phone' => "Tel\u{202E}",
        'label_email' => '  Mail  ',
        'label_website' => 42,
    ]);

    expect($options->labelNif)->toBeNull()
        ->and($options->labelAeCard)->toBeNull()
        ->and($options->labelPhone)->toBeNull()
        ->and($options->labelEmail)->toBe('Mail')
        ->and($options->labelWebsite)->toBeNull();
});

it('keeps the new options when a layout is saved and read back', function () {
    $options = LayoutOptions::fromArray(['show_website' => false, 'show_phone' => false, 'label_nif' => 'N° fiscal']);
    $copy = LayoutOptions::fromArray($options->toArray());

    expect($copy->showWebsite)->toBeFalse()->and($copy->showPhone)->toBeFalse()->and($copy->showAddress)->toBeTrue()
        ->and($copy->labelNif)->toBe('N° fiscal')
        ->and($copy->toArray())->toBe($options->toArray());
});

it('saves them from the layout form and refuses a label that is too long', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'En-tete', 'base_style' => 'detailed', 'options' => ['show_website' => false, 'label_nif' => str_repeat('a', 41)]])
        ->call('create')
        ->assertHasFormErrors(['options.label_nif']);

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'En-tete', 'base_style' => 'detailed', 'options' => ['show_website' => false, 'label_nif' => 'N° fiscal']])
        ->call('create')
        ->assertHasNoFormErrors();

    $saved = DocumentLayout::query()->where('name', 'En-tete')->firstOrFail()->layoutOptions();
    expect($saved->showWebsite)->toBeFalse()->and($saved->labelNif)->toBe('N° fiscal');
});
