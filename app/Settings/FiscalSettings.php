<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Tax deadlines (IFU, CASNOS, etc.) entered by the owner: no legal
 * date is hard-coded in the application.
 */
class FiscalSettings extends Settings
{
    /**
     * `@phpstan-var` and not `@var`: the settings library reads `@var` and does not
     * understand `array{...}` shapes.
     *
     * @phpstan-var list<array{label: string, day: int, month: int, notice_days: int}>
     */
    public array $deadlines;

    public static function group(): string
    {
        return 'fiscal';
    }
}
