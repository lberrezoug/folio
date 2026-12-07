<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The "Remember me" checkbox has disappeared from the login. A cookie set before
 * this deployment would remain valid as long as the account's remember_token does not
 * change: it is renewed once for all accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->orderBy('id')->pluck('id')->each(
            fn (int|string $id) => DB::table('users')->where('id', $id)->update(['remember_token' => Str::random(60)]),
        );
    }

    public function down(): void
    {
        // Nothing to restore: the old tokens must no longer be used.
    }
};
