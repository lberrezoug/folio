<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\ReadController;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Http\Middleware\Api\EnsureApiEnabled;
use App\Support\Api\ApiResponse;
use Illuminate\Support\Facades\Route;

/*
| Read-only API, prefix /api. Off by default (Settings > API). GET only; documented in
| docs/api.md and docs/openapi.yaml.
*/

$token = AuthenticateApiToken::class;
$needs = fn (ApiAbility $ability): string => AuthenticateApiToken::class.':'.$ability->value;

Route::middleware(EnsureApiEnabled::class)->group(function () use ($token, $needs): void {
    Route::prefix('v1')->controller(ReadController::class)->group(function () use ($token, $needs): void {
        Route::get('status', 'status')->middleware($token);
        Route::get('companies', 'companies')->middleware($needs(ApiAbility::Companies));
        Route::get('companies/{company}', 'company')->middleware($needs(ApiAbility::Companies));
        Route::get('companies/{company}/contacts', 'companyContacts')->middleware($needs(ApiAbility::Contacts));
        Route::get('contacts', 'contacts')->middleware($needs(ApiAbility::Contacts));
        Route::get('contracts', 'contracts')->middleware($needs(ApiAbility::Engagements));
        Route::get('missions', 'missions')->middleware($needs(ApiAbility::Engagements));
        Route::get('deletions', 'deletions')->middleware($token);
    });

    // Everything else under /api, any method: a JSON 404, never the redirect of the web fallback.
    Route::any('{path?}', fn () => ApiResponse::notFound())->where('path', '.*');
});
