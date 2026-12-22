<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Drafts created by the API: public identifiers on quotes and tasks, the name of the token a
 * record comes from, and lines waiting for a price. Existing identifiers are derived from the
 * record, as in the first API migration: a restored older backup gets the same ones.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const IDENTIFIED = ['sales_documents', 'mission_tasks'];

    /** @var list<string> */
    private const ORIGIN = ['sales_documents', 'missions'];

    public function up(): void
    {
        foreach (self::IDENTIFIED as $name) {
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

        foreach (self::ORIGIN as $name) {
            Schema::table($name, function (Blueprint $table): void {
                // A copy, not a key: it stays readable once the token is gone.
                $table->string('api_token_name', 100)->nullable();
            });
        }

        Schema::table('sales_document_lines', function (Blueprint $table): void {
            $table->decimal('unit_price', 14, 2)->nullable()->change();
        });
    }

    /**
     * Lines still without a price become lines at 0: the older schema cannot tell them apart.
     */
    public function down(): void
    {
        DB::table('sales_document_lines')->whereNull('unit_price')->update(['unit_price' => 0]);

        Schema::table('sales_document_lines', function (Blueprint $table): void {
            $table->decimal('unit_price', 14, 2)->nullable(false)->change();
        });

        foreach (self::ORIGIN as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('api_token_name');
            });
        }

        foreach (self::IDENTIFIED as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropUnique(['public_id']);
                $table->dropIndex(['updated_at']);
                $table->dropColumn('public_id');
            });
        }
    }
};
