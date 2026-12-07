<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Validated JSON of the "free" style (elements placed on an A4 page); null for the other styles.
        Schema::table('document_layouts', function (Blueprint $table) {
            $table->json('free_design')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('document_layouts', function (Blueprint $table) {
            $table->dropColumn('free_design');
        });
    }
};
