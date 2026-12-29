<?php

use App\Support\Backup\DatabaseLoader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The migrations of the API drafts run on databases that already hold records.
 */
it('goes up, down and up again on existing records', function () {
    $older = DB::table('migrations')->where('migration', '<', '2026_12_22')->pluck('migration')->all();
    app(DatabaseLoader::class)->rebuild(['migrations' => $older]);
    $times = ['created_at' => '2026-01-15 10:00:00', 'updated_at' => '2026-01-15 10:00:00'];

    $company = DB::table('companies')->insertGetId(['legal_name' => 'Client SPA', ...$times]);
    $quote = DB::table('sales_documents')->insertGetId([
        'type' => 'quote', 'status' => 'accepted', 'number' => 'DEV-2026-001', 'company_id' => $company, 'subject' => 'x', 'total' => '1500.50', ...$times,
    ]);
    $line = [
        'sales_document_id' => $quote, 'description' => 'Work', 'quantity' => '1', 'unit' => 'flat',
        'unit_price' => '1500.50', 'total' => '1500.50', ...$times,
    ];
    DB::table('sales_document_lines')->insert($line);
    $mission = DB::table('missions')->insertGetId(['company_id' => $company, 'title' => 'Work', ...$times]);
    DB::table('mission_tasks')->insert([['mission_id' => $mission, 'title' => 'One', ...$times], ['mission_id' => $mission, 'title' => 'Two', ...$times]]);

    // An issued invoice is frozen: nothing it holds may change.
    $invoice = DB::table('invoices')->insertGetId([
        'type' => 'standard', 'status' => 'issued', 'number' => 'FAC-2026-001', 'company_id' => $company, 'subject' => 'x', 'total' => '1500.50',
        'issued_on' => '2026-01-15', 'due_on' => '2026-02-15', ...$times,
    ]);
    DB::table('invoice_lines')->insert(['invoice_id' => $invoice, ...array_diff_key($line, ['sales_document_id' => 0])]);
    DB::table('payments')->insert(['invoice_id' => $invoice, 'paid_on' => '2026-01-20', 'amount' => '500.00', 'method' => 'cash', ...$times]);
    DB::table('credit_notes')->insert(['number' => 'AV-2026-001', 'invoice_id' => $invoice, 'issued_on' => '2026-01-21', 'reason' => 'x', 'amount' => '10.00', ...$times]);
    $records = fn (): array => [(array) DB::table('payments')->first(), (array) DB::table('credit_notes')->first()];
    $accounting = $records();
    $frozen = (array) DB::table('invoices')->where('id', $invoice)->first();
    $frozenLine = (array) DB::table('invoice_lines')->first();

    $identifiers = fn (): array => [
        ...DB::table('invoices')->orderBy('id')->pluck('public_id')->all(),
        ...DB::table('sales_documents')->orderBy('id')->pluck('public_id')->all(),
        ...DB::table('mission_tasks')->orderBy('id')->pluck('public_id')->all(),
        ...DB::table('payments')->pluck('public_id')->all(),
        ...DB::table('credit_notes')->pluck('public_id')->all(),
    ];
    // Settings have their own folder and are rolled back with the rest.
    $steps = count(array_filter(
        [...glob(database_path('migrations/*.php')) ?: [], ...glob(database_path('settings/*.php')) ?: []],
        fn (string $file): bool => basename($file) >= '2026_12_22',
    ));

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    $first = $identifiers();

    expect(array_unique(array_filter($first)))->toHaveCount(6)
        ->and(array_map(fn (array $now, array $before): array => array_intersect_key($now, $before), $records(), $accounting))->toEqual($accounting)
        ->and(array_intersect_key((array) DB::table('invoices')->where('id', $invoice)->first(), $frozen))->toEqual($frozen)
        ->and((array) DB::table('invoice_lines')->first())->toEqual($frozenLine)
        ->and((float) DB::table('sales_document_lines')->value('unit_price'))->toBe(1500.5);

    // A line without a price has no equivalent in the older schema: it becomes 0.
    DB::table('sales_document_lines')->insert([...$line, 'unit_price' => null, 'total' => '0']);

    $this->artisan('migrate:rollback', ['--force' => true, '--step' => $steps])->assertSuccessful();

    expect(Schema::hasTable('api_references'))->toBeFalse()
        ->and(Schema::hasTable('prepared_missions'))->toBeFalse()
        ->and(Schema::hasTable('api_task_references'))->toBeFalse()
        ->and(Schema::hasColumn('mission_tasks', 'api_token_name'))->toBeFalse()
        ->and(Schema::hasColumn('sales_documents', 'public_id'))->toBeFalse()
        ->and(Schema::hasColumn('missions', 'api_token_name'))->toBeFalse()
        ->and(Schema::hasColumn('companies', 'api_token_name'))->toBeFalse()
        ->and($records())->toEqual($accounting)
        ->and((array) DB::table('invoices')->where('id', $invoice)->first())->toEqual($frozen)
        ->and(DB::table('sales_document_lines')->orderBy('id')->pluck('unit_price')->map(fn (mixed $price): float => (float) $price)->all())->toBe([1500.5, 0.0]);

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    // Derived from the record: the same after a restore of an older backup.
    expect($identifiers())->toBe($first);
});
