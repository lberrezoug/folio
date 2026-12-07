<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mission sheets (kick-off, delivery, closing): structured data validated per kind by
        // App\Support\Missions\SheetData, stored encrypted (contacts, access provided). A text column: an
        // encrypted value is not valid JSON. Once issued, a sheet only accepts the signed scan.
        Schema::create('mission_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->text('data');
            $table->date('issued_on')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->timestamps();

            $table->index(['mission_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mission_sheets');
    }
};
