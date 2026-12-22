<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Invoices in the API: public identifier, name of the token a draft comes from, and lines
 * waiting for a price. Query builder on purpose: issued invoices are frozen at the model level,
 * and nothing they print changes here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable();
            $table->string('api_token_name', 100)->nullable();
        });

        DB::table('invoices')->orderBy('id')->select(['id', 'created_at'])->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('invoices')->where('id', $row->id)->update([
                    'public_id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "folio:invoices:{$row->id}:{$row->created_at}")->toString(),
                ]);
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->unique('public_id');
            $table->index('updated_at');
        });

        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->decimal('unit_price', 14, 2)->nullable()->change();
        });
    }

    /**
     * Lines still without a price become lines at 0. They only exist in drafts.
     */
    public function down(): void
    {
        DB::table('invoice_lines')->whereNull('unit_price')->update(['unit_price' => 0]);

        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->decimal('unit_price', 14, 2)->nullable(false)->change();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropIndex(['updated_at']);
            $table->dropColumn(['public_id', 'api_token_name']);
        });
    }
};
