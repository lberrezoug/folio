<?php

use App\Actions\Contracts\IssueContract;
use App\Models\Contract;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * 20 addenda of the same contract issued at the very same time: numbers -A1 to
 * -A20 with no gap or duplicate. As for invoices, no RefreshDatabase
 * (child processes must see the rows) and no in-memory SQLite.
 */

const CONCURRENT_ADDENDA = 20;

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

it('numbers 20 simultaneous addenda from -A1 to -A20', function () {
    $parent = Contract::factory()->create();
    app(IssueContract::class)->handle($parent);

    $ids = collect(range(1, CONCURRENT_ADDENDA))->map(
        fn (): int => Contract::factory()->addendumOf($parent)->create()->id,
    );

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

    $startAt = (string) (microtime(true) + 6);

    $results = Process::pool(function (Pool $pool) use ($ids, $env, $startAt): void {
        foreach ($ids as $id) {
            $pool->path(base_path())->env($env)->timeout(180)
                ->command([PHP_BINARY, 'tests/Support/issue-addendum.php', (string) $id, $startAt]);
        }
    })->start()->wait();

    $failures = $results->collect()->reject->successful()
        ->map(fn ($result): string => trim($result->errorOutput().$result->output()));

    expect($failures->all())->toBe([]);

    $expected = array_map(fn (int $n): string => "{$parent->number}-A{$n}", range(1, CONCURRENT_ADDENDA));
    $printed = $results->collect()->map(fn ($result): string => trim($result->output()))->all();
    $stored = Contract::query()->where('parent_id', $parent->id)->pluck('number')->all();

    sort($expected);
    sort($printed);
    sort($stored);

    expect($printed)->toBe($expected)->and($stored)->toBe($expected);
})->group('concurrency');
