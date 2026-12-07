<?php

use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * Truly simultaneous issuances: 100 PHP processes, each with its own
 * connection, each issue one draft. The drafts must be committed
 * to the database to be seen by the processes: no RefreshDatabase here, the
 * test database is reset before and after.
 *
 * In-memory SQLite is not shared between processes: this test only runs
 * on MariaDB (composer test:mariadb, CI).
 */

const CONCURRENT_ISSUES = 100;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Real concurrency: run composer test:mariadb.');
    }

    $this->artisan('migrate:fresh');
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->artisan('migrate:fresh');
    }
});

it('assigns 100 consecutive numbers to 100 simultaneous issuances', function () {
    $ids = collect(range(1, CONCURRENT_ISSUES))->map(function (): int {
        $invoice = Invoice::factory()->create();
        $invoice->lines()->create(['description' => 'Conseil', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);

        return $invoice->id;
    });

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
    ];

    // All processes start, then wait for this same instant to issue.
    $startAt = (string) (microtime(true) + 8);

    $results = Process::pool(function (Pool $pool) use ($ids, $env, $startAt): void {
        foreach ($ids as $id) {
            $pool->path(base_path())->env($env)->timeout(180)
                ->command([PHP_BINARY, 'tests/Support/issue-invoice.php', (string) $id, $startAt]);
        }
    })->start()->wait();

    $failures = $results->collect()->reject->successful()
        ->map(fn ($result): string => trim($result->errorOutput().$result->output()));

    expect($failures->all())->toBe([]);

    $year = CarbonImmutable::now()->year;
    $expected = array_map(fn (int $n): string => sprintf('FAC-%d-%03d', $year, $n), range(1, CONCURRENT_ISSUES));

    $printed = $results->collect()->map(fn ($result): string => trim($result->output()))->sort()->values()->all();
    $stored = Invoice::query()->whereNotNull('number')->orderBy('number')->pluck('number')->all();

    expect($printed)->toBe($expected)
        ->and($stored)->toBe($expected)
        ->and(DB::table('document_counters')->where(['type' => 'invoice', 'year' => $year])->value('last_number'))
        ->toEqual(CONCURRENT_ISSUES);
})->group('concurrency');
