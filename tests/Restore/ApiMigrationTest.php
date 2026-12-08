<?php

use App\Models\Company;
use App\Support\Backup\DatabaseLoader;
use Illuminate\Support\Facades\DB;

/*
 * The migration of the read-only API runs on databases that already hold records.
 */
it('gives existing records stable identifiers and finds the existing clients', function () {
    $older = DB::table('migrations')->where('migration', '<', '2026_12_09')->pluck('migration')->all();
    $seed = function () use ($older): array {
        app(DatabaseLoader::class)->rebuild(['migrations' => $older]);
        $at = '2026-01-15 10:00:00';
        $times = ['created_at' => $at, 'updated_at' => $at];

        $client = DB::table('companies')->insertGetId(['legal_name' => 'Client SPA', ...$times]);
        DB::table('companies')->insert(['legal_name' => 'Prospect SPA', ...$times]);
        DB::table('contacts')->insert(['company_id' => $client, 'last_name' => 'Haddad', ...$times]);
        DB::table('contracts')->insert([
            'type' => 'contract', 'status' => 'signed', 'number' => 'CTR-2026-001', 'company_id' => $client, 'title' => 'Support', ...$times,
        ]);

        // A cancelled mission does not make a client.
        $cancelled = DB::table('companies')->insertGetId(['legal_name' => 'Cancelled SPA', ...$times]);
        DB::table('missions')->insert(['company_id' => $cancelled, 'title' => 'Dropped', 'status' => 'cancelled', ...$times]);

        $of = fn (string $name): int => DB::table('companies')->insertGetId(['legal_name' => $name, ...$times]);
        DB::table('invoices')->insert(['type' => 'standard', 'status' => 'issued', 'number' => 'FAC-2026-001', 'company_id' => $of('Invoiced SPA'), 'subject' => 'x', ...$times]);
        DB::table('sales_documents')->insert(['type' => 'quote', 'status' => 'accepted', 'number' => 'DEV-2026-001', 'company_id' => $of('Quoted SPA'), 'subject' => 'x', ...$times]);
        DB::table('missions')->insert(['company_id' => $of('Mission SPA'), 'title' => 'Work', 'status' => 'planned', ...$times]);
        DB::table('contracts')->insert(['type' => 'nda', 'status' => 'signed', 'number' => 'CTR-2026-002', 'company_id' => $of('Nda SPA'), 'title' => 'Nda', ...$times]);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        return [
            DB::table('companies')->orderBy('id')->pluck('public_id')->all(),
            DB::table('contacts')->pluck('public_id')->all(),
            DB::table('contracts')->pluck('public_id')->all(),
        ];
    };

    $first = $seed();

    expect(array_filter(array_merge(...$first)))->toHaveCount(10)
        ->and(array_unique(array_merge(...$first)))->toHaveCount(10)
        ->and(Company::query()->sharedByApi()->pluck('legal_name')->all())->toBe(['Client SPA', 'Invoiced SPA', 'Quoted SPA', 'Mission SPA'])
        ->and(Company::query()->whereNotNull('api_shared_at')->count())->toBe(4)
        // The same older database migrated again, as after a restore: the same identifiers.
        ->and($seed())->toBe($first);
});
