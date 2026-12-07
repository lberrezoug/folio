<?php

namespace App\Support\Api;

use App\Models\ApiToken;
use App\Settings\ApiSettings;
use Illuminate\Support\Str;

/**
 * Closes the API when the data it served is replaced (restore, data reset): tokens destroyed,
 * API off, new dataset identifier. The owner turns it on again and creates new tokens.
 */
final class ApiAccess
{
    public function __construct(private readonly TokenSeal $seal) {}

    public function reset(): void
    {
        $this->seal->clear();
        ApiToken::query()->delete();

        $settings = app(ApiSettings::class);
        $settings->refresh();
        $settings->enabled = false;
        $settings->dataset_id = (string) Str::uuid();
        $settings->save();
    }
}
