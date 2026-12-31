<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\ActionController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ContractController;
use App\Http\Controllers\Api\V1\DraftController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MissionController;
use App\Http\Controllers\Api\V1\PdfController;
use App\Http\Controllers\Api\V1\ReadController;
use App\Http\Controllers\Api\V1\TaskController;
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
        Route::get('companies/{company}/details', 'companyDetails')->middleware($needs(ApiAbility::CompanyDetails));
        Route::get('contacts/{contact}/details', 'contactDetails')->middleware($needs(ApiAbility::ContactDetails));
        Route::get('contracts/{contract}', 'contract')->middleware($needs(ApiAbility::Contracts));
        Route::get('payments', 'payments')->middleware($needs(ApiAbility::Payments));
        Route::get('credit-notes', 'creditNotes')->middleware($needs(ApiAbility::Payments));
        Route::get('contacts', 'contacts')->middleware($needs(ApiAbility::Contacts));
        Route::get('contracts', 'contracts')->middleware($needs(ApiAbility::Engagements));
        Route::get('missions', 'missions')->middleware($needs(ApiAbility::Engagements));
        Route::get('missions/{mission}', 'mission')->middleware($needs(ApiAbility::Engagements));
        Route::get('missions/{mission}/tasks', 'missionTasks')->middleware($needs(ApiAbility::Tasks));
        Route::get('quotes', 'quotes')->middleware($needs(ApiAbility::Quotes));
        Route::get('quotes/{quote}', 'quote')->middleware($needs(ApiAbility::Quotes));
        Route::get('invoices', 'invoices')->middleware($needs(ApiAbility::Invoices));
        Route::get('invoices/{invoice}', 'invoice')->middleware($needs(ApiAbility::Invoices));
        Route::get('deletions', 'deletions')->middleware($token);
    });

    Route::prefix('v1')->controller(DraftController::class)->middleware($needs(ApiAbility::Drafts))->group(function (): void {
        Route::post('quotes', 'quote');
        Route::post('quotes/{quote}/mission', 'mission');
    });

    Route::prefix('v1')->controller(MissionController::class)->group(function () use ($needs): void {
        Route::get('missions/{mission}/details', 'show')->middleware($needs(ApiAbility::MissionDetails));
        Route::post('missions', 'store')->middleware($needs(ApiAbility::MissionWrites));
        Route::patch('missions/{mission}', 'update')->middleware($needs(ApiAbility::MissionWrites));
        Route::delete('missions/{mission}', 'destroy')->middleware($needs(ApiAbility::MissionDeletes));
    });

    Route::prefix('v1')->controller(TaskController::class)->group(function () use ($needs): void {
        Route::post('missions/{mission}/tasks', 'store')->middleware($needs(ApiAbility::TaskWrites));
        Route::patch('missions/{mission}/tasks', 'reorder')->middleware($needs(ApiAbility::TaskWrites));
        Route::delete('tasks/{task}', 'destroy')->middleware($needs(ApiAbility::TaskDeletes));
        // Tokens with drafts:write keep what they could already do.
        Route::patch('tasks/{task}', 'update')->middleware($needs(ApiAbility::TaskWrites).','.ApiAbility::Drafts->value);
    });

    Route::prefix('v1')->controller(InvoiceController::class)->middleware($needs(ApiAbility::InvoiceDrafts))->group(function (): void {
        Route::post('invoices', 'standard');
        Route::post('quotes/{quote}/deposit-invoice', 'deposit');
        Route::post('quotes/{quote}/balance-invoice', 'balance');
    });

    Route::prefix('v1')->group(function () use ($needs): void {
        Route::post('companies', [CompanyController::class, 'store'])->middleware($needs(ApiAbility::CompanyWrites));
        Route::patch('companies/{company}', [CompanyController::class, 'update'])->middleware($needs(ApiAbility::CompanyWrites));
        Route::post('companies/{company}/contacts', [ContactController::class, 'store'])->middleware($needs(ApiAbility::ContactWrites));
        Route::patch('contacts/{contact}', [ContactController::class, 'update'])->middleware($needs(ApiAbility::ContactWrites));
        Route::post('contracts', [ContractController::class, 'store'])->middleware($needs(ApiAbility::ContractDrafts));
        Route::patch('contracts/{contract}', [ContractController::class, 'update'])->middleware($needs(ApiAbility::ContractDrafts));
    });

    // Actions that cannot be taken back: one permission each, limited per day.
    Route::prefix('v1')->controller(ActionController::class)->group(function () use ($needs): void {
        Route::post('quotes/{quote}/issue', 'issueQuote')->middleware($needs(ApiAbility::QuoteIssue));
        Route::post('quotes/{quote}/refuse', 'refuseQuote')->middleware($needs(ApiAbility::QuoteIssue));
        Route::post('quotes/{quote}/send', 'sendQuote')->middleware($needs(ApiAbility::QuoteSend));
        Route::post('quotes/{quote}/accept', 'acceptQuote')->middleware($needs(ApiAbility::QuoteAccept));
        Route::post('invoices/{invoice}/issue', 'issueInvoice')->middleware($needs(ApiAbility::InvoiceIssue));
        Route::post('invoices/{invoice}/payments', 'payInvoice')->middleware($needs(ApiAbility::PaymentWrites));
    });

    Route::prefix('v1')->controller(PdfController::class)->middleware($needs(ApiAbility::Documents))->group(function (): void {
        Route::get('quotes/{quote}/pdf', 'quote');
        Route::get('invoices/{invoice}/pdf', 'invoice');
    });

    // Everything else under /api, any method: a JSON 404, never the redirect of the web fallback.
    Route::any('{path?}', fn () => ApiResponse::notFound())->where('path', '.*');
});
