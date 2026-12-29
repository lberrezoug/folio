<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks added by the API: the name of the token on the task, and the references of its client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mission_tasks', function (Blueprint $table): void {
            // A copy, not a key: it stays readable once the token is gone.
            $table->string('api_token_name', 100)->nullable();
        });

        // Unique per mission, unlike the other references. A row outlives its task: one deleted in
        // Folio is not added again by a repeated request.
        Schema::create('api_task_references', function (Blueprint $table): void {
            $table->id();
            // Public identifiers, not keys: a prepared mission has its own before it exists.
            $table->uuid('mission_public_id');
            $reference = $table->string('reference', 100);

            // The default collation of MariaDB ignores case: "a-1" and "A-1" would be one reference.
            if (in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
                $reference->collation('utf8mb4_bin');
            }

            $table->uuid('task_public_id')->unique();
            $table->string('token_name', 100);
            $table->timestamps();
            $table->unique(['mission_public_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_task_references');

        Schema::table('mission_tasks', function (Blueprint $table): void {
            $table->dropColumn('api_token_name');
        });
    }
};
