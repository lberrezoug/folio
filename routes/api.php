<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\DraftController;
use App\Http\Controllers\Api\V1\ReadController;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Http\Middleware\Api\EnsureApiEnabled;
use App\Support\Api\ApiResponse;
use Illuminate\Support\Facades\Route;

/*
| API, prefix /api. Off by default (Settings > API). Reads, and drafts for the tokens allowed to
| write them; documented in docs/api.md and docs/openapi.yaml.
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
        Route::get('missions/{mission}', 'mission')->middleware($needs(ApiAbility::Engagements));
        Route::get('missions/{mission}/tasks', 'missionTasks')->middleware($needs(ApiAbility::Tasks));
        Route::get('quotes', 'quotes')->middleware($needs(ApiAbility::Quotes));
        Route::get('quotes/{quote}', 'quote')->middleware($needs(ApiAbility::Quotes));
        Route::get('deletions', 'deletions')->middleware($token);
    });

    Route::prefix('v1')->controller(DraftController::class)->middleware($needs(ApiAbility::Drafts))->group(function (): void {
        Route::post('quotes', 'quote');
        Route::post('quotes/{quote}/mission', 'mission');
        Route::patch('tasks/{task}', 'task');
    });

    // Everything else under /api, any method: a JSON 404, never the redirect of the web fallback.
    Route::any('{path?}', fn () => ApiResponse::notFound())->where('path', '.*');
});
