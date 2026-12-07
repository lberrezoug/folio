<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Balance invoices (acceptance report) and time-and-materials invoices (time sheet) attached to their mission.
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('mission_id')->nullable()->after('quote_id')->constrained()->restrictOnDelete();
            $table->foreignId('time_sheet_id')->nullable()->after('mission_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('time_sheet_id');
            $table->dropConstrainedForeignId('mission_id');
        });
    }
};
