<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Settings\ManageTax;
use App\Filament\Pages\Settings\SettingsIndex;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\SettingsMenu;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Resource;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function settingsIndexUrlOf(string $class): string
{
    return is_subclass_of($class, Resource::class) ? $class::getUrl('index') : $class::getUrl();
}

it('lists every settings screen for the owner, grouped by topic', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $response = $this->get(SettingsIndex::getUrl())->assertOk()
        ->assertSee('Réglages généraux')
        ->assertSee('Réglages des modules')
        ->assertSee('Entreprise')
        ->assertSee('Ventes et facturation');

    foreach (SettingsMenu::classes() as $class) {
        $response->assertSee(settingsIndexUrlOf($class), false);
    }
});

it('shows the accountant only the screens the accountant may open', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $response = $this->get(SettingsIndex::getUrl())->assertOk();

    foreach (SettingsMenu::classes() as $class) {
        $allowed = is_subclass_of($class, Resource::class) ? $class::canViewAny() : $class::canAccess();
        $allowed
            ? $response->assertSee(settingsIndexUrlOf($class), false)
            : $response->assertDontSee(settingsIndexUrlOf($class), false);
    }

    expect(ManageTax::canAccess())->toBeFalse();
});

it('reaches the settings from the user menu, not from the sidebar', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $this->get(Dashboard::getUrl())->assertOk()
        ->assertSee(SettingsIndex::getUrl(), false)
        ->assertDontSee(ManageTax::getUrl(), false)
        ->assertDontSee(UserResource::getUrl('index'), false);

    foreach (SettingsMenu::classes() as $class) {
        expect($class::shouldRegisterNavigation())->toBeFalse();
    }
});

it('links every settings screen back to the settings page', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $this->get(ManageTax::getUrl())->assertOk()->assertSee('fo-settings-back', false);
    $this->get(UserResource::getUrl('index'))->assertOk()->assertSee('fo-settings-back', false);
    $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('fo-settings-back', false);
});

it('labels the settings blocks and topics in French and English', function () {
    foreach (['fr', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach (['general', 'modules'] as $section) {
            expect(__('settings_menu.sections.'.$section))->not->toStartWith('settings_menu.');
        }

        foreach (['company', 'security', 'mail', 'data', 'prospecting', 'sales', 'missions'] as $theme) {
            expect(__('themes.'.$theme))->not->toStartWith('themes.');
        }
    }
});
