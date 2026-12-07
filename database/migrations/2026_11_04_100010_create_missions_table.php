<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A mission stems from a quote and/or a contract (at least one, checked
        // by CreateMission). The daily rate is used for the time-and-materials invoice.
        Schema::create('missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_document_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->restrictOnDelete();
            $table->string('title');
            $table->string('status', 16)->default('planned')->index();
            $table->date('starts_on')->nullable()->index();
            $table->date('planned_end_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->decimal('daily_rate', 14, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missions');
    }
};
