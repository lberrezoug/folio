<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contracts, amendments and NDAs; `type` tells them apart. The number exists
        // only at issuance: CTR-YYYY-NNN, or the parent contract's number + -A1, -A2...
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->index();
            $table->string('status', 16)->default('draft')->index();
            $table->string('number', 40)->nullable()->unique();
            $table->foreignId('parent_id')->nullable()->constrained('contracts')->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_document_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('templates')->restrictOnDelete();
            $table->unsignedInteger('template_version')->nullable();
            $table->string('title');
            $table->longText('body');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('signed_on')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
