<?php

use App\Documents\Brand\BrandKitFactory;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Settings\IdentitySettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $identity = app(IdentitySettings::class);
    $identity->first_name = 'Karim';
    $identity->last_name = 'Benali';
    $identity->display_name = null;
    $identity->save();
});

function headerNameInvoiceHtml(): string
{
    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);

    return app(InvoicePdf::class)->html($invoice->fresh());
}

it('prints the first and last name on the first line of the header, with nothing added', function () {
    $html = headerNameInvoiceHtml();

    expect($html)->toContain('<div class="identity-name">Karim BENALI</div>')
        ->not->toContain('Auto-entrepreneur</div>')
        ->not->toContain('— Auto-entrepreneur');
});

it('prints the chosen name instead when the identity has one', function () {
    $identity = app(IdentitySettings::class);
    $identity->display_name = 'Studio Benali & Fils';
    $identity->save();

    expect(headerNameInvoiceHtml())->toContain('<div class="identity-name">Studio Benali &amp; Fils</div>')
        ->not->toContain('Karim BENALI</div>');
});

it('falls back to the name when the chosen one is blank', function () {
    $identity = app(IdentitySettings::class);
    $identity->display_name = '   ';
    $identity->save();

    expect(headerNameInvoiceHtml())->toContain('<div class="identity-name">Karim BENALI</div>');
});

it('uses the same name on the brand of proposals', function () {
    $identity = app(IdentitySettings::class);

    expect(app(BrandKitFactory::class)->make()->identityName)->toBe('Karim BENALI');

    $identity->display_name = 'Studio Benali';
    $identity->save();

    expect(app(BrandKitFactory::class)->make()->identityName)->toBe('Studio Benali');
});

it('lets the owner set it in the identity settings, as plain text of 100 characters at most', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)->fillForm(['display_name' => str_repeat('a', 101)])->call('save')->assertHasFormErrors(['display_name']);
    Livewire::test(ManageIdentity::class)->fillForm(['display_name' => "Studio\nBenali"])->call('save')->assertHasFormErrors(['display_name']);
    Livewire::test(ManageIdentity::class)->fillForm(['display_name' => 'Studio Benali'])->call('save')->assertHasNoFormErrors();

    expect(app(IdentitySettings::class)->display_name)->toBe('Studio Benali');
});
