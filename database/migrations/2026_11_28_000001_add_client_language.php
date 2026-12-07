<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Language of each client (company, contact) and language frozen on client documents.
 * Null on a client = the documents default (config/locales.php). A document gets its
 * language when it is issued; documents already issued stay French.
 * Templates get a language and an optional activity (ANAE domain or activity code).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const DOCUMENT_TABLES = ['invoices', 'sales_documents', 'contracts', 'documents'];

    public function up(): void
    {
        foreach (['companies', 'contacts'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('locale', 10)->nullable();
            });
        }

        foreach (self::DOCUMENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('locale', 10)->nullable();
            });

            // Query builder on purpose: issued documents are frozen at the model level.
            DB::table($table)->where('status', '!=', 'draft')->update(['locale' => 'fr']);
        }

        Schema::table('templates', function (Blueprint $table): void {
            $table->string('locale', 10)->default('fr');
            $table->string('activity', 6)->nullable();
            $table->dropUnique(['key']);
            $table->unique(['key', 'locale']);
            $table->index('activity');
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropUnique(['key', 'locale']);
            $table->dropIndex(['activity']);
            $table->dropColumn(['locale', 'activity']);
            $table->unique('key');
        });

        foreach ([...self::DOCUMENT_TABLES, 'companies', 'contacts'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('locale');
            });
        }
    }
};
