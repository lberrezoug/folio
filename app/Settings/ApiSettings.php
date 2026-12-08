<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Read-only API. Off by default. The dataset identifier changes when the data is replaced
 * (restore, reset): a client that sees a new one reads everything again.
 */
class ApiSettings extends Settings
{
    public bool $enabled;

    public string $dataset_id;

    public static function group(): string
    {
        return 'api';
    }
}
