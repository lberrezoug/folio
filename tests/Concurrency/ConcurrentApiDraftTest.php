<?php

use App\Enums\ApiAbility;
use App\Models\ApiReference;
use App\Models\ApiTaskReference;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\SalesDocument;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Support\Api\ApiRevision;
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

/**
 * Sends the bodies to the path at the same instant; returns the answers ("status id") counted.
 *
 * @param  string|list<string>  $path  the same for all, or one per body
 * @param  list<array<string, mixed>|object>  $bodies
 * @return array<string, int>
 */
function simultaneousDrafts(string|array $path, array $bodies, ApiAbility $ability, int $tokens = 1): array
{
    Mail::fake();
    $settings = app(ApiSettings::class);
    $settings->enabled = true;
    $settings->save();
    $owner = User::factory()->create();
    $plain = array_map(fn (): string => app(ApiTokens::class)->issue($owner, 'Test client', [$ability])->plainText, range(1, $tokens));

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
        'FOLIO_TEST_SEAL' => (string) config('folio.api.seal_path'),
    ];
    $startAt = (string) (microtime(true) + 4);

    $results = Process::pool(function (Pool $pool) use ($path, $bodies, $env, $startAt, $plain): void {
        foreach ($bodies as $i => $body) {
            $pool->path(base_path())->env([...$env, 'FOLIO_TEST_TOKEN' => $plain[$i % count($plain)]])->timeout(60)
                ->command([PHP_BINARY, 'tests/Support/create-api-draft.php', is_array($path) ? $path[$i] : $path, (string) json_encode($body), $startAt]);
        }
    })->start()->wait();

    return $results->collect()->map(fn ($result): string => trim($result->output().$result->errorOutput()))->countBy()->all();
}

it('creates one draft for 15 simultaneous identical requests', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $body = [
        'company_id' => $company->public_id, 'subject' => 'Same request', 'external_reference' => 'SAME-1',
        'lines' => [['label' => 'Item', 'quantity' => '1', 'unit' => 'flat']],
    ];

    $answers = simultaneousDrafts('/api/v1/quotes', array_fill(0, 15, $body), ApiAbility::Drafts);
    $id = SalesDocument::query()->sole()->public_id;

    expect($answers)->toEqual(["201 {$id}" => 1, "200 {$id}" => 14])
        ->and(ApiReference::query()->count())->toBe(1);
})->group('concurrency');

it('creates one balance invoice for 10 simultaneous requests with different references', function () {
    $quote = SalesDocument::factory()->for(Company::factory()->create(['api_sharing' => 'always']))->hasLines(1)->accepted()->create();

    $answers = simultaneousDrafts(
        "/api/v1/quotes/{$quote->public_id}/balance-invoice",
        array_map(fn (int $i): array => ['external_reference' => "B-{$i}"], range(1, 10)),
        ApiAbility::InvoiceDrafts,
    );
    $id = Invoice::query()->sole()->public_id;

    expect($answers)->toEqual(["201 {$id}" => 1, '409' => 9])
        ->and(ApiReference::query()->count())->toBe(1);
})->group('concurrency');

it('adds each task once for 15 simultaneous requests that overlap', function () {
    $mission = Mission::factory()->for(Company::factory()->create(['api_sharing' => 'always']))->create();
    $task = fn (int $i): array => ['title' => "Task {$i}", 'external_reference' => "T-{$i}"];

    $answers = simultaneousDrafts(
        "/api/v1/missions/{$mission->public_id}/tasks",
        array_map(fn (int $i): array => ['tasks' => [$task($i % 3), $task($i % 3 + 1)]], range(1, 15)),
        ApiAbility::TaskWrites,
    );

    expect(array_diff(array_keys($answers), [200, 201]))->toBe([])
        ->and($mission->tasks()->pluck('title')->sort()->values()->all())->toBe(['Task 0', 'Task 1', 'Task 2', 'Task 3'])
        ->and($mission->tasks()->distinct()->count('position'))->toBe(4)
        ->and(ApiTaskReference::query()->count())->toBe(4);
})->group('concurrency');

it('issues an invoice once for 10 simultaneous requests, with one number', function () {
    $invoice = Invoice::factory()->for(Company::factory()->create(['api_sharing' => 'always']))->hasLines(1, ['unit_price' => '1000.00'])->create();

    $answers = simultaneousDrafts("/api/v1/invoices/{$invoice->public_id}/issue", array_fill(0, 10, ['expected_total' => '1000.00']), ApiAbility::InvoiceIssue);

    expect($answers)->toEqual(["200 {$invoice->public_id}" => 10])
        ->and($invoice->fresh()->number)->toEndWith('-001')
        ->and(DB::table('document_counters')->where('type', 'invoice')->value('last_number'))->toEqual(1)
        ->and(DB::table('api_tokens')->value('actions_count'))->toEqual(1);
})->group('concurrency');

it('never collects more than the invoice with 10 simultaneous payments', function () {
    $invoice = Invoice::factory()->for(Company::factory()->create(['api_sharing' => 'always']))->hasLines(1, ['unit_price' => '1000.00'])->issued()->create();

    $answers = simultaneousDrafts(
        "/api/v1/invoices/{$invoice->public_id}/payments",
        array_map(fn (int $i): array => ['external_reference' => "P-{$i}", 'paid_on' => now()->toDateString(), 'amount' => '400.00', 'method' => 'cash'], range(1, 10)),
        ApiAbility::PaymentWrites,
    );

    expect($answers['409'] ?? 0)->toBe(8)->and(array_sum($answers))->toBe(10)
        ->and(DB::table('payments')->count())->toBe(2)
        ->and((string) $invoice->fresh()->paid_total)->toBe('800.00')
        ->and(DB::table('api_tokens')->value('actions_count'))->toEqual(2);
})->group('concurrency');

it('respects the daily limit under simultaneous requests', function () {
    $settings = app(ApiSettings::class);
    $settings->daily_actions = 3;
    $settings->save();
    $invoice = Invoice::factory()->for(Company::factory()->create(['api_sharing' => 'always']))->hasLines(1, ['unit_price' => '1000.00'])->issued()->create();

    $answers = simultaneousDrafts(
        "/api/v1/invoices/{$invoice->public_id}/payments",
        array_map(fn (int $i): array => ['external_reference' => "P-{$i}", 'paid_on' => now()->toDateString(), 'amount' => '1.00', 'method' => 'cash'], range(1, 10)),
        ApiAbility::PaymentWrites,
    );

    expect($answers['429'] ?? 0)->toBe(7)->and(DB::table('payments')->count())->toBe(3);
})->group('concurrency');

it('issues 30 different invoices at once, each with its own number', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $invoices = Invoice::factory()->count(30)->for($company)->hasLines(1, ['unit_price' => '1000.00'])->create();

    $answers = simultaneousDrafts(
        $invoices->map(fn (Invoice $invoice): string => "/api/v1/invoices/{$invoice->public_id}/issue")->all(),
        array_fill(0, 30, ['expected_total' => '1000.00']),
        ApiAbility::InvoiceIssue,
        // One token each: with a single one, its own lock would put them in a queue.
        tokens: 30,
    );
    $numbers = Invoice::query()->orderBy('number')->pluck('number')->map(fn (?string $number): int => (int) substr((string) $number, -3))->all();

    expect(array_keys($answers))->each->toStartWith('200 ')
        ->and($numbers)->toBe(range(1, 30));
})->group('concurrency');

it('deletes a mission once for 10 simultaneous requests', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $mission = Mission::factory()->for($company)->for(SalesDocument::factory()->for($company), 'quote')->create();
    MissionTask::factory()->count(3)->for($mission)->create();

    $answers = simultaneousDrafts("DELETE /api/v1/missions/{$mission->public_id}?revision=".ApiRevision::of($mission->fresh()), array_fill(0, 10, (object) []), ApiAbility::MissionDeletes);

    expect($answers["200 {$mission->public_id}"] ?? 0)->toBe(1)->and($answers['404'] ?? 0)->toBe(9)
        ->and(Mission::query()->count())->toBe(0)
        ->and(DB::table('api_tokens')->value('actions_count'))->toEqual(1);
})->group('concurrency');
