<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Requests read from the inbound mailbox (website form and direct e-mails).
        // Personal data encrypted; the sender is found through its blind index.
        Schema::create('inbound_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('message_hash', 64)->unique();
            $table->string('source', 20);
            // Name of the configured website form that matched, if any.
            $table->string('source_name')->nullable();
            $table->string('status', 20)->index();
            $table->dateTime('received_at')->index();
            $table->text('from_name')->nullable();
            $table->text('from_email');
            $table->char('from_email_hash', 64)->index();
            $table->text('phone')->nullable();
            $table->text('company_name')->nullable();
            $table->text('subject')->nullable();
            $table->text('deadline')->nullable();
            $table->mediumText('body');
            // Contact matching the declared address: proposed, attached only when the owner confirms.
            $table->foreignId('suggested_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_requests');
    }
};
