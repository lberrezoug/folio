<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('base_style', 20);
            $table->json('options')->nullable();
            $table->timestamps();
        });

        // The primary key allows a single default layout per document type.
        Schema::create('document_layout_defaults', function (Blueprint $table) {
            $table->string('document_type', 20)->primary();
            $table->foreignId('document_layout_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_layout_defaults');
        Schema::dropIfExists('document_layouts');
    }
};
