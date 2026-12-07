<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copy of the owner's own general terms (PDF, Settings > Documents) attached to a quote when
 * it was first sent: a resend attaches the same text even if the settings file changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $table): void {
            $table->string('terms_file_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table): void {
            $table->dropColumn('terms_file_path');
        });
    }
};
