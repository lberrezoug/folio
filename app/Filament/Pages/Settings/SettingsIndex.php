<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\SettingsMenu;
use Filament\Pages\Page;

/**
 * Settings page reached from the user menu: every settings screen the user may open.
 */
class SettingsIndex extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'parametres';

    protected string $view = 'filament.pages.settings-index';

    public function getTitle(): string
    {
        return __('settings_menu.title');
    }

    public function getSubheading(): string
    {
        return __('settings_menu.subheading');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['sections' => SettingsMenu::sections()];
    }
}
