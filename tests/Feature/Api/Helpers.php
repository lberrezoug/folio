<?php

use App\Enums\ApiAbility;
use App\Models\ApiToken;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Support\Api\ApiTokens;

/** Turns the API on, as the settings page does. */
function apiEnable(bool $enabled = true): void
{
    $settings = app(ApiSettings::class);
    $settings->enabled = $enabled;
    $settings->save();
}

/**
 * Real token of an active owner.
 *
 * @param  list<ApiAbility>|null  $abilities  every ability when null
 * @param  list<string>  $ips
 * @return array{0: ApiToken, 1: string}
 */
function apiToken(?array $abilities = null, array $ips = [], ?User $owner = null, int $days = 90): array
{
    $issued = app(ApiTokens::class)->issue(
        $owner ?? User::factory()->create(),
        'Test client',
        $abilities ?? ApiAbility::cases(),
        $days,
        $ips,
    );

    return [$issued->token, $issued->plainText];
}

/** Keeps the seal file of the test suite away from the one of the development instance. */
function apiIsolateSeal(): void
{
    config(['folio.api.seal_path' => storage_path('framework/testing/api-seal-'.uniqid().'.json')]);
}
