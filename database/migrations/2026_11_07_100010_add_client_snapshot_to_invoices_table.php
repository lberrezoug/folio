<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Client details frozen at issuance (encrypted by the model): the
        // accounting document stays intact if the contact is later anonymized.
        Schema::table('invoices', function (Blueprint $table) {
            $table->text('client_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('client_snapshot');
        });
    }
};
