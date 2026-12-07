<?php

namespace App\Filament\Pages;

use App\Enums\InterfaceStyle;
use App\Settings\AppearanceSettings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Folio dashboard (widgets in app/Filament/Widgets).
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = 'folio-home';

    /**
     * In the glass style the dashboard is reached from the pill at the top left of the top bar.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return AppearanceSettings::currentStyle() !== InterfaceStyle::Glass;
    }

    /**
     * @return array<string, ?int>
     */
    public function getColumns(): array
    {
        // Wide screens: the whole dashboard fits in one screen (revenue + month, then
        // today's tasks, collections and pipeline side by side).
        return ['default' => 1, 'lg' => 2, 'xl' => 3];
    }

    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'fo-dashboard'];
    }

    public function getHeader(): View
    {
        $name = trim((string) Auth::user()?->name);

        return view('filament.pages.dashboard-header', [
            'date' => Str::ucfirst(CarbonImmutable::today()->locale(app()->getLocale())->translatedFormat('l j F Y')),
            'greeting' => $name === '' ? __('dashboard.greeting') : __('dashboard.greeting_name', ['name' => Str::before($name, ' ')]),
        ]);
    }
}
