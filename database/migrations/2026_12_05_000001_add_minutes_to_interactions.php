<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Structured meeting minutes (context, need, goal, decisions, actions...), JSON encrypted by the
        // model like the summary and validated by App\Support\Crm\MeetingMinutesData.
        Schema::table('interactions', function (Blueprint $table) {
            $table->text('minutes')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('interactions', function (Blueprint $table) {
            $table->dropColumn('minutes');
        });
    }
};
