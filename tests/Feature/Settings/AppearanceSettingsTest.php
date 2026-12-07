<?php

use App\Enums\AccentColor;
use App\Enums\InterfaceFont;
use App\Enums\InterfaceStyle;
use App\Filament\Pages\Settings\ManageAppearance;
use App\Models\User;
use App\Settings\AppearanceSettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('uses Geist by default for text and headings', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get('/app')
        ->assertOk()
        ->assertSee("--font-family: 'Geist Sans'", false);

    expect(AppearanceSettings::currentFont())->toBe(InterfaceFont::Geist);
});

it('lets the owner pick another bundled font, applied to every page', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);

    Livewire::test(ManageAppearance::class)
        ->assertSee('Manrope')
        ->fillForm(['font' => 'manrope'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(AppearanceSettings::class)->font)->toBe('manrope');

    $this->get('/app')->assertOk()->assertSee("--font-family: 'Manrope'", false);
});

it('refuses a font that is not bundled', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageAppearance::class)
        ->fillForm(['font' => "Comic Sans'; } body { color: red"])
        ->call('save')
        ->assertHasFormErrors(['font']);

    expect(app(AppearanceSettings::class)->font)->toBe('geist');
});

it('falls back to the default font when the stored value is unknown', function () {
    $settings = app(AppearanceSettings::class);
    $settings->font = 'removed-font';
    $settings->save();

    expect(AppearanceSettings::currentFont())->toBe(InterfaceFont::Geist);
});

it('keeps the appearance page for the owner only', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(ManageAppearance::getUrl())
        ->assertForbidden();
});

it('has every font label in French and English', function () {
    foreach (['fr', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach (InterfaceFont::cases() as $font) {
            expect($font->getLabel())->not->toStartWith('appearance.')
                ->and($font->getDescription())->not->toStartWith('appearance.');
        }
    }
});

it('uses the glass style with the blue accent by default, light or dark as each user prefers', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get('/app')
        ->assertOk()
        ->assertSee("classList.add('fo-glass')", false);

    expect(AppearanceSettings::currentStyle())->toBe(InterfaceStyle::Glass)
        ->and(AppearanceSettings::currentAccent())->toBe(AccentColor::Blue)
        ->and(Filament::getPanel('app')->isDarkModeForced())->toBeFalse();
});

it('goes back to the classic look on request', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageAppearance::class)
        ->fillForm(['style' => 'classic', 'accent' => 'blue'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->get('/app')->assertOk()->assertDontSee("classList.add('fo-glass')", false);
});

it('applies the chosen accent to the glass style', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageAppearance::class)
        ->fillForm(['style' => 'glass', 'accent' => 'red'])
        ->call('save')
        ->assertHasNoFormErrors();

    $page = $this->get('/app')->assertOk();

    $page->assertSee("classList.add('fo-glass')", false);

    expect(AppearanceSettings::currentAccent())->toBe(AccentColor::Red);
});

it('refuses an unknown style or accent', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageAppearance::class)
        ->fillForm(['style' => 'neon', 'accent' => 'pink'])
        ->call('save')
        ->assertHasFormErrors(['style', 'accent']);
});
