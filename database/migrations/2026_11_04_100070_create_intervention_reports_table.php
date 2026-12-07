<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Intervention report (time-and-materials or on site), kit template section 6. Hours as
        // HH:MM strings: the time type does not have the same format depending on the engine.
        Schema::create('intervention_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->restrictOnDelete();
            $table->date('intervened_on');
            $table->string('site')->nullable();
            $table->string('arrived_at', 5)->nullable();
            $table->string('left_at', 5)->nullable();
            $table->text('request');
            $table->text('work_done');
            $table->string('result', 16);
            $table->text('recommendations')->nullable();
            $table->unsignedInteger('billed_minutes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intervention_reports');
    }
};
