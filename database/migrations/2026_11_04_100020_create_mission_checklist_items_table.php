<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Copy of the labels from the settings when the mission is created.
        Schema::create('mission_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 16);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('label');
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['mission_id', 'phase', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mission_checklist_items');
    }
};
