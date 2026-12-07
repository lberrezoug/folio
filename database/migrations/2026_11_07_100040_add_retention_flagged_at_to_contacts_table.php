<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Filled every night by folio:flag-dormant-prospects: prospect to anonymize.
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('retention_flagged_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['retention_flagged_at']);
            $table->dropColumn('retention_flagged_at');
        });
    }
};
