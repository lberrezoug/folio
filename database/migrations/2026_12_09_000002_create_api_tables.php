<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Access tokens of the read-only API. Only the SHA-256 fingerprint is stored. Not part of
        // the backups, hence no foreign key towards users (a restore replaces that table).
        Schema::create('api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->json('abilities');
            $table->json('allowed_ips')->nullable();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // Records the API no longer returns (deleted or withdrawn). Identifiers only.
        Schema::create('api_removals', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 10);
            $table->uuid('public_id');
            $table->string('reason', 10);
            $table->timestamp('removed_at')->index();
            $table->unique(['type', 'public_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_removals');
        Schema::dropIfExists('api_tokens');
    }
};
