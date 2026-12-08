<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Read-only API: a stable public identifier on the records it returns, and which companies it
 * shares. Existing identifiers are derived from the record, so that running this migration
 * again on a restored older database gives the same ones. Query builder on purpose: no model
 * event, and issued documents are frozen at the model level.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['companies', 'contacts', 'contracts', 'missions'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->uuid('public_id')->nullable();
            });

            DB::table($name)->orderBy('id')->select(['id', 'created_at'])->chunkById(500, function ($rows) use ($name): void {
                foreach ($rows as $row) {
                    DB::table($name)->where('id', $row->id)->update([
                        'public_id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "folio:{$name}:{$row->id}:{$row->created_at}")->toString(),
                    ]);
                }
            });

            Schema::table($name, function (Blueprint $table): void {
                $table->unique('public_id');
                $table->index('updated_at');
            });
        }

        Schema::table('companies', function (Blueprint $table): void {
            $table->string('api_sharing', 10)->default('auto');
            $table->timestamp('client_since')->nullable();
            $table->timestamp('api_shared_at')->nullable();
        });

        $now = now();
        $clients = DB::table('invoices')->whereNotNull('number')->select('company_id')
            ->union(DB::table('sales_documents')->where('status', 'accepted')->select('company_id'))
            ->union(DB::table('contracts')->where('status', 'signed')->where('type', '!=', 'nda')->select('company_id'))
            ->union(DB::table('missions')->where('status', '!=', 'cancelled')->select('company_id'))
            ->pluck('company_id');

        foreach ($clients->chunk(500) as $ids) {
            DB::table('companies')->whereIn('id', $ids->all())->update(['client_since' => $now, 'api_shared_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['api_sharing', 'client_since', 'api_shared_at']);
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropUnique(['public_id']);
                $table->dropIndex(['updated_at']);
                $table->dropColumn('public_id');
            });
        }
    }
};
