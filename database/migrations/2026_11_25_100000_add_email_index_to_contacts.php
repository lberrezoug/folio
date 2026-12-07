<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blind index (App\Support\Crm\EmailIndex): contact e-mails are encrypted.
        Schema::table('contacts', function (Blueprint $table): void {
            $table->char('email_hash', 64)->nullable()->index();
        });

        // Secondary addresses of a contact (e.g. a personal address used on the website form).
        Schema::create('contact_emails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->text('email');
            $table->char('email_hash', 64)->unique();
            $table->timestamps();
        });

        Artisan::call('folio:contacts:reindex-emails');
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_emails');
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex(['email_hash']);
            $table->dropColumn('email_hash');
        });
    }
};
