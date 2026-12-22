<?php

use App\Enums\ApiAbility;
use App\Models\ApiReference;
use App\Models\Company;
use App\Models\SalesDocument;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Support\Api\ApiTokens;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;

/*
 * The same creation sent many times at once, each from its own PHP process: one draft only.
 * MariaDB only, like the numbering tests.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Real concurrency: run composer test:mariadb.');
    }

    $this->artisan('migrate:fresh');
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        File::delete(config('folio.api.seal_path'));
        $this->artisan('migrate:fresh');
    }
});

it('creates one draft for 15 simultaneous identical requests', function () {
    Mail::fake();
    $settings = app(ApiSettings::class);
    $settings->enabled = true;
    $settings->save();
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $issued = app(ApiTokens::class)->issue(User::factory()->create(), 'Test client', [ApiAbility::Drafts]);

    $connection = (string) config('database.default');
    $database = (array) config("database.connections.{$connection}");
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => $connection,
        'DB_HOST' => (string) $database['host'],
        'DB_PORT' => (string) $database['port'],
        'DB_DATABASE' => (string) $database['database'],
        'DB_USERNAME' => (string) $database['username'],
        'DB_PASSWORD' => (string) $database['password'],
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'FOLIO_TEST_TOKEN' => $issued->plainText,
        'FOLIO_TEST_SEAL' => (string) config('folio.api.seal_path'),
    ];
    $startAt = (string) (microtime(true) + 4);

    $results = Process::pool(function (Pool $pool) use ($company, $env, $startAt): void {
        foreach (range(1, 15) as $ignored) {
            $pool->path(base_path())->env($env)->timeout(60)
                ->command([PHP_BINARY, 'tests/Support/create-api-draft.php', $company->public_id, $startAt]);
        }
    })->start()->wait();

    $answers = $results->collect()->map(fn ($result): string => trim($result->output().$result->errorOutput()))->countBy();
    $id = SalesDocument::query()->sole()->public_id;

    expect($answers->all())->toEqual(["201 {$id}" => 1, "200 {$id}" => 14])
        ->and(ApiReference::query()->count())->toBe(1);
})->group('concurrency');
