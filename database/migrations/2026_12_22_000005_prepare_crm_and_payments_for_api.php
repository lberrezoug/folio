<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Companies, contacts and contracts written by the API (name of the token), payments and credit
 * notes read by it (public identifier). Query builder on purpose: payments and credit notes are
 * accounting records, frozen at the model level.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const IDENTIFIED = ['payments', 'credit_notes'];

    /** @var list<string> */
    private const ORIGIN = ['companies', 'contacts', 'contracts'];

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
                $table->string('api_token_name', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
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
