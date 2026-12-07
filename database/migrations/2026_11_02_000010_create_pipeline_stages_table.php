<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->string('color', 7);
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->timestamps();
        });

        // Initial stages: inserted here so they exist in production without a seeder.
        $stages = [
            ['Contacté', '#94a3b8', false, false],
            ['Qualifié', '#60a5fa', false, false],
            ['Découverte faite', '#818cf8', false, false],
            ['Proposition envoyée', '#a78bfa', false, false],
            ['Signé', '#34d399', true, false],
            ['En cours', '#22c55e', true, false],
            ['Facturé', '#16a34a', true, false],
            ['Payé', '#15803d', true, false],
            ['Perdu', '#f87171', false, true],
        ];

        $now = now();

        DB::table('pipeline_stages')->insert(array_map(
            fn (array $stage, int $index): array => [
                'name' => $stage[0],
                'sort_order' => $index + 1,
                'color' => $stage[1],
                'is_won' => $stage[2],
                'is_lost' => $stage[3],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $stages,
            array_keys($stages),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_stages');
    }
};
