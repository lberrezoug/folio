<?php

use App\Enums\InterfaceStyle;
use App\Models\User;
use App\Settings\AppearanceSettings;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('opens every menu section by default, in both interface styles', function (InterfaceStyle $style) {
    $settings = app(AppearanceSettings::class);
    $settings->style = $style->value;
    $settings->save();

    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $groups = Filament::getPanel('app')->getNavigationGroups();

    expect($groups)->not->toBeEmpty();

    foreach ($groups as $group) {
        expect($group->isCollapsed())->toBeFalse();
    }
})->with([InterfaceStyle::Glass, InterfaceStyle::Classic]);

it('keeps the menu sections collapsible by hand', function () {
    expect(Filament::getPanel('app')->hasCollapsibleNavigationGroups())->toBeTrue();
});
