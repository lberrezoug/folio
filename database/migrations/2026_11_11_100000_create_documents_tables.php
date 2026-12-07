<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Multi-page document (proposal...): the draft lives in `blocks`.
        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('status', 16)->default('draft')->index();
            $table->string('title');
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_document_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('template_version');
            $table->json('blocks');
            $table->timestamps();
        });

        // Finalized version: blocks, prices and PDF frozen, with the file fingerprint.
        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('blocks');
            $table->json('pricing')->nullable();
            $table->string('pdf_path');
            $table->char('pdf_sha256', 64);
            $table->unsignedInteger('pdf_size');
            $table->unsignedInteger('page_count');
            $table->string('engine', 16);
            $table->dateTime('finalized_at');
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->string('sent_to')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
