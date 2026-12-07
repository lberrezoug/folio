<?php

namespace App\Filament\Support;

/**
 * Topics shared by the Settings and Help pages: icon and colour tone (CSS class
 * fo-tone-theme-<key>) of each column. Labels come from lang/<locale>/themes.php.
 */
final class Themes
{
    private const ICONS = [
        'start' => 'folio-home',
        'company' => 'folio-id-card',
        'security' => 'folio-shield',
        'mail' => 'folio-mail',
        'data' => 'folio-archive-down',
        'prospecting' => 'folio-target',
        'sales' => 'folio-receipt',
        'missions' => 'folio-briefcase',
        'settings' => 'folio-gear',
    ];

    public static function icon(string $key): string
    {
        return self::ICONS[$key] ?? 'folio-help';
    }

    public static function label(string $key): string
    {
        return __('themes.'.$key);
    }
}
