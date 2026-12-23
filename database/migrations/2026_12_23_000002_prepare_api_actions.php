<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actions that commit the business, done through the API: daily count per token, the record a
 * repeatable request was about, and the name of the token on the payments it recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_tokens', function (Blueprint $table): void {
            $table->date('actions_on')->nullable();
            $table->unsignedInteger('actions_count')->default(0);
            $table->date('limit_alerted_on')->nullable();
        });

        Schema::table('api_references', function (Blueprint $table): void {
            $table->uuid('target')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('api_token_name', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('api_token_name');
        });

        Schema::table('api_references', function (Blueprint $table): void {
            $table->dropColumn('target');
        });

        Schema::table('api_tokens', function (Blueprint $table): void {
            $table->dropColumn(['actions_on', 'actions_count', 'limit_alerted_on']);
        });
    }
};
