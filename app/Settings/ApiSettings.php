<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * API. Off by default. The dataset identifier changes when the data is replaced
 * (restore, reset): a client that sees a new one reads everything again.
 */
class ApiSettings extends Settings
{
    public bool $enabled;

    public string $dataset_id;

    /** Companies on Automatic are shared before they become clients. */
    public bool $share_all;

    /** Actions that commit the business (issue, send, accept, collect) allowed per token and per day. */
    public int $daily_actions;

    public static function group(): string
    {
        return 'api';
    }
}
