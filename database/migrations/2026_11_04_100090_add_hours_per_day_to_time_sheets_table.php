<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hours per day retained at validation: changing the setting later
        // no longer alters the PDF or the quantity of a validated sheet.
        Schema::table('time_sheets', function (Blueprint $table) {
            $table->unsignedSmallInteger('hours_per_day')->nullable()->after('total_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('time_sheets', function (Blueprint $table) {
            $table->dropColumn('hours_per_day');
        });
    }
};
