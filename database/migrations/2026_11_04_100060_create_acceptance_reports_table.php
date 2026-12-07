<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Acceptance report: decision and signature set by SignAcceptanceReport;
        // once signed, it no longer changes, except for lifting reservations.
        Schema::create('acceptance_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->restrictOnDelete();
            $table->date('delivered_on')->nullable();
            $table->text('deliverables');
            $table->string('decision', 16)->nullable();
            $table->text('reserves')->nullable();
            $table->date('reserves_due_on')->nullable();
            $table->date('reserves_lifted_on')->nullable();
            $table->text('refusal_reason')->nullable();
            $table->date('signed_on')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acceptance_reports');
    }
};
