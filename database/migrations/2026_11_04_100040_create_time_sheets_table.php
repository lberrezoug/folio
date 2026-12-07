<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One sheet per mission and per month; once validated by the client, it freezes its times.
        Schema::create('time_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('total_minutes')->default(0);
            $table->date('validated_on')->nullable();
            $table->string('validated_by')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->timestamps();

            $table->unique(['mission_id', 'year', 'month']);
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->foreign('time_sheet_id')->references('id')->on('time_sheets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropForeign(['time_sheet_id']);
        });

        Schema::dropIfExists('time_sheets');
    }
};
