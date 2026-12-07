<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contracts are no longer generated from a template: the owner attaches the document they
 * wrote themselves (file_path, private disk); Folio numbers it, tracks it and keeps the
 * signed version. The generated body and the template link are dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->string('file_path')->nullable()->after('title');
        });

        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('template_id');
            $table->dropColumn(['template_version', 'body']);
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();
            $table->unsignedInteger('template_version')->nullable();
            $table->longText('body')->nullable();
            $table->dropColumn('file_path');
        });
    }
};
