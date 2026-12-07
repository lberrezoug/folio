<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('pipeline_stage_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->decimal('estimated_amount', 14, 2)->nullable();
            $table->unsignedTinyInteger('probability')->default(10);
            // Kanban position (Flowforge): decimal, no string sorting that depends on collation.
            $table->decimal('position', 20, 10)->nullable();
            $table->string('next_action')->nullable();
            $table->date('next_action_date')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['pipeline_stage_id', 'position'], 'unique_position_per_column');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
    }
};
