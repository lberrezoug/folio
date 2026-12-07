<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mission_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('status', 16)->default('todo')->index();
            $table->date('due_on')->nullable();
            $table->date('done_on')->nullable()->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Duration in whole minutes; time_sheet_id (foreign key added with
        // the time sheets table) freezes the time once the sheet is validated.
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mission_task_id')->nullable()->constrained('mission_tasks')->nullOnDelete();
            $table->date('worked_on')->index();
            $table->unsignedInteger('minutes');
            $table->text('description');
            $table->unsignedBigInteger('time_sheet_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('mission_tasks');
    }
};
