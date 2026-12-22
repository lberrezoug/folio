<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // External references received by the API. A row outlives its record: a draft deleted in
        // Folio is not created again by a repeated request.
        Schema::create('api_references', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 10);
            $reference = $table->string('reference', 100);

            // The default collation of MariaDB ignores case: "a-1" and "A-1" would be one reference.
            if (in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
                $reference->collation('utf8mb4_bin');
            }

            $table->uuid('public_id');
            $table->string('token_name', 100);
            $table->timestamps();
            $table->unique(['type', 'reference']);
            $table->unique(['type', 'public_id']);
        });

        // Mission described through the API, created when its quote is accepted. The row is
        // deleted at that moment: the mission takes over its public identifier.
        Schema::create('prepared_missions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_document_id')->unique()->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('title');
            // List of {id, title}: the public identifiers of the future tasks.
            $table->json('tasks');
            $table->string('api_token_name', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prepared_missions');
        Schema::dropIfExists('api_references');
    }
};
