<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quotes and proformas share the same structure; `type` tells them apart.
        Schema::create('sales_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->index();
            // Assigned at issuance only: a draft has no number.
            $table->string('number', 32)->nullable()->unique();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('source_quote_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $table->string('subject');
            $table->text('payment_terms')->nullable();
            $table->unsignedSmallInteger('validity_days')->default(30);
            $table->date('issued_on')->nullable();
            $table->date('valid_until')->nullable()->index();
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 16);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();

            $table->index(['sales_document_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_document_lines');
        Schema::dropIfExists('sales_documents');
    }
};
