<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dunning drafts: created at night, sent only once approved.
        Schema::create('dunning_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('step_days');
            $table->string('channel', 16);
            $table->string('template_key');
            $table->text('recipient')->nullable(); // encrypted by the model
            $table->string('subject');
            $table->text('body');
            $table->string('status', 16)->default('draft');
            $table->date('generated_on');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['invoice_id', 'step_days']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dunning_drafts');
    }
};
