<?php

use App\Documents\Brand\BrandKitFactory;
use App\Enums\DocumentTheme;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Models\User;
use App\Settings\IdentitySettings;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function brandIdentity(array $values = []): IdentitySettings
{
    $identity = app(IdentitySettings::class);
    $identity->fill($values + [
        'first_name' => 'Karim',
        'last_name' => 'Benali',
        'activity' => 'Organisation d\'événements d\'entreprise',
        'email' => 'contact@example.dz',
        'phone' => '0550 00 00 00',
        'ae_card_number' => 'AE-123',
        'nif' => '123456789012345',
        'primary_color' => '#14213D',
    ])->save();

    return $identity;
}

it('provides the default values of the brand kit', function () {
    $identity = app(IdentitySettings::class);

    expect($identity->accent_color)->toBe('#B4622D')
        ->and($identity->document_theme)->toBe('cabinet')
        ->and($identity->footer_text)->toBeNull()
        ->and($identity->legal_mentions)->toBeNull();
});

it('builds the brand kit from the settings', function () {
    brandIdentity(['accent_color' => '#0F6B6B', 'document_theme' => 'technique']);

    $brand = app(BrandKitFactory::class)->make();

    expect($brand->theme)->toBe(DocumentTheme::Technique)
        ->and($brand->primary)->toBe('#14213D')
        ->and($brand->accent)->toBe('#0F6B6B')
        ->and($brand->soft)->toMatch('/^#[0-9a-f]{6}$/')
        ->and($brand->monogram)->toBe('KB')
        ->and($brand->holderName)->toBe('Karim BENALI')
        ->and($brand->identityName)->toBe('Karim BENALI')
        ->and($brand->legalLine)->toBe('Carte auto-entrepreneur n° AE-123 · NIF 123456789012345')
        ->and($brand->footerText)->toBe('Karim BENALI — Organisation d\'événements d\'entreprise · contact@example.dz')
        ->and($brand->logo)->toBeNull();
});

it('takes the footer and legal notices entered', function () {
    brandIdentity(['footer_text' => 'Pied personnalisé', 'legal_mentions' => 'Mentions particulières']);

    $brand = app(BrandKitFactory::class)->make();

    expect($brand->footerText)->toBe('Pied personnalisé')
        ->and($brand->legalMentions)->toBe('Mentions particulières');
});

it('falls back to the defaults when a color or the theme is corrupted', function () {
    brandIdentity([
        'primary_color' => 'red;} body{display:none',
        'accent_color' => 'javascript:alert(1)',
        'document_theme' => 'inconnu',
    ]);

    $brand = app(BrandKitFactory::class)->make();

    expect($brand->primary)->toBe('#14213D')
        ->and($brand->accent)->toBe('#B4622D')
        ->and($brand->theme)->toBe(DocumentTheme::Cabinet);
});

it('attaches the PNG logo as a data URI', function () {
    Storage::fake('local');
    $path = UploadedFile::fake()->image('logo.png', 40, 40)->storeAs('branding', 'logo.png', 'local');
    brandIdentity(['logo_path' => $path]);

    expect(app(BrandKitFactory::class)->make()->logo)->toStartWith('data:image/png;base64,');
});

it('falls back to a monogram when there is no name', function () {
    brandIdentity(['first_name' => null, 'last_name' => null]);

    expect(app(BrandKitFactory::class)->make()->monogram)->toBe('—');
});

it('saves the theme and accent color from the Identity page', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm([
            'primary_color' => '#14213D',
            'accent_color' => '#0F6B6B',
            'document_theme' => 'technique',
            'footer_text' => 'Pied de page',
            'legal_mentions' => 'Mentions',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(IdentitySettings::class)->refresh();
    expect($settings->accent_color)->toBe('#0F6B6B')
        ->and($settings->document_theme)->toBe('technique')
        ->and($settings->footer_text)->toBe('Pied de page');
});

it('refuses an unknown theme from the Identity page', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['primary_color' => '#14213D', 'accent_color' => '#0F6B6B', 'document_theme' => 'inconnu'])
        ->call('save')
        ->assertHasFormErrors(['document_theme']);
});

it('attaches a sanitised SVG logo as a data URI', function () {
    Storage::fake('local');
    Storage::disk('local')->put('branding/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10"/></svg>');
    brandIdentity(['logo_dark_path' => 'branding/logo.svg']);

    $brand = app(BrandKitFactory::class)->make();
    $svg = base64_decode(substr((string) $brand->logoOnDark, strlen('data:image/svg+xml;base64,')));

    expect($brand->logoOnDark)->toStartWith('data:image/svg+xml;base64,')
        ->and($svg)->toContain('<rect')->not->toContain('script')
        ->and($brand->hasLogo())->toBeTrue()
        ->and($brand->withoutLogos()->hasLogo())->toBeFalse()
        ->and($brand->withoutLogos()->monogram)->toBe('KB');
});

it('ignores a logo that is not a usable SVG', function () {
    Storage::fake('local');
    Storage::disk('local')->put('branding/logo.svg', '<html><script>alert(1)</script></html>');
    brandIdentity(['logo_path' => 'branding/logo.svg']);

    expect(app(BrandKitFactory::class)->make()->logo)->toBeNull();
});
