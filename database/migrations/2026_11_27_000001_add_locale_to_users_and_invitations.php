<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Interface language of the account (config/locales.php); null = default language.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 10)->nullable()->after('role');
        });

        // Language chosen by the inviter: the invitation e-mail and the new account use it.
        Schema::table('user_invitations', function (Blueprint $table): void {
            $table->string('locale', 10)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('locale'));
        Schema::table('user_invitations', fn (Blueprint $table) => $table->dropColumn('locale'));
    }
};
