<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Brochure" type templates: a list of blocks instead of an HTML body.
        Schema::table('templates', function (Blueprint $table): void {
            $table->json('blocks')->nullable();
        });

        Schema::table('template_versions', function (Blueprint $table): void {
            $table->json('blocks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('template_versions', function (Blueprint $table): void {
            $table->dropColumn('blocks');
        });

        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn('blocks');
        });
    }
};
