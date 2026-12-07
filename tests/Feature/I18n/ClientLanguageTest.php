<?php

use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueInvoice;
use App\Enums\ServiceUnit;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Mail\SalesDocumentMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Support\AmountInWords;
use App\Support\Locales;
use Filament\Facades\Filament;
use Livewire\Livewire;

function clientLanguageQuote(Company $company, ?Contact $contact = null): SalesDocument
{
    return SalesDocument::factory()->for($company)
        ->hasLines(1, ['description' => 'Audit', 'quantity' => '1', 'unit' => ServiceUnit::Flat, 'unit_price' => '1250'])
        ->accepted()
        ->create(['contact_id' => $contact?->id, 'subject' => 'Audit', 'total' => '1250.00']);
}

it('writes the documents of an English-speaking client in English, legal mentions also in French', function () {
    $company = Company::factory()->create(['locale' => 'en']);
    $html = app(SalesDocumentPdf::class)->html(clientLanguageQuote($company));

    expect($html)->toContain('QUOTE No.')
        ->toContain('<th>Description</th>')
        ->toContain(e("TVA non applicable — auto-entrepreneur soumis à l'IFU"))
        ->toContain('VAT not applicable')
        ->toContain('Arrêté le présent devis à la somme de : mille deux cent cinquante dinars algériens.')
        ->toContain('This quote is drawn up for the sum of: one thousand two hundred and fifty Algerian dinars.')
        ->not->toContain('Désignation');
});

it('keeps French documents free of translations', function () {
    $html = app(SalesDocumentPdf::class)->html(clientLanguageQuote(Company::factory()->create()));

    expect($html)->toContain('DEVIS N°')
        ->not->toContain('VAT not applicable');
});

it('takes the contact language before the company language', function () {
    $company = Company::factory()->create(['locale' => 'fr']);
    $contact = Contact::factory()->for($company)->create(['locale' => 'en']);

    expect(clientLanguageQuote($company, $contact)->documentLocale())->toBe('en')
        ->and(clientLanguageQuote($company)->documentLocale())->toBe('fr');
});

it('freezes the language of an invoice when it is issued', function () {
    $company = Company::factory()->create(['locale' => 'en']);
    $invoice = app(CreateDepositInvoice::class)->handle(clientLanguageQuote($company));
    app(IssueInvoice::class)->handle($invoice);

    $company->update(['locale' => 'fr']);
    $invoice = Invoice::query()->findOrFail($invoice->id);

    expect($invoice->locale)->toBe('en')
        ->and(app(InvoicePdf::class)->html($invoice))->toContain('INVOICE No.');
});

it('sends the client e-mail in the client language', function () {
    $quote = clientLanguageQuote(Company::factory()->create(['locale' => 'en']));

    expect((new SalesDocumentMail($quote, 'Subject', 'Body'))->locale)->toBe('en');
});

it('uses the template in the client language, else the default one with a warning', function () {
    Template::factory()->create(['key' => 'envoi-devis', 'locale' => 'fr', 'body' => 'Bonjour']);

    expect(Template::forKey('envoi-devis', 'en')->locale)->toBe('fr')
        ->and(Template::missingLanguageWarning(['envoi-devis'], 'en'))->toContain('envoi-devis')
        ->and(Template::missingLanguageWarning(['envoi-devis'], 'fr'))->toBeNull();

    Template::factory()->create(['key' => 'envoi-devis', 'locale' => 'en', 'body' => 'Hello']);

    expect(Template::forKey('envoi-devis', 'en')->body)->toBe('Hello')
        ->and(Template::missingLanguageWarning(['envoi-devis'], 'en'))->toBeNull();
});

it('keeps the language of the document being rendered in nested calls', function () {
    $inner = Locales::forDocuments(fn (): string => Locales::forDocuments(fn (): string => app()->getLocale()), 'en');

    expect($inner)->toBe('en')
        ->and(Locales::forDocuments(fn (): string => app()->getLocale()))->toBe(Locales::documents());
});

it('writes amounts in English words', function (string $amount, string $words) {
    expect(AmountInWords::english($amount))->toBe($words);
})->with([
    ['1', 'one Algerian dinar'],
    ['21', 'twenty-one Algerian dinars'],
    ['100.50', 'one hundred Algerian dinars and fifty centimes'],
    ['1000000', 'one million Algerian dinars'],
    ['2500075.01', 'two million five hundred thousand and seventy-five Algerian dinars and one centime'],
]);

it('lets the owner choose the language of a company, and refuses an unknown one', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateCompany::class)
        ->fillForm(['legal_name' => 'Acme Ltd', 'locale' => 'en'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Company::query()->where('legal_name', 'Acme Ltd')->value('locale'))->toBe('en');

    Livewire::test(CreateCompany::class)
        ->fillForm(['legal_name' => 'Other', 'locale' => 'xx'])
        ->call('create')
        ->assertHasFormErrors(['locale']);
});
