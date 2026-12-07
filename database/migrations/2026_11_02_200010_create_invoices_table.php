<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deposit, balance, time-and-materials and simple invoices; `type` tells them apart.
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->index();
            // Assigned at issuance only: a draft has no number.
            $table->string('number', 32)->nullable()->unique();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $table->string('subject');
            $table->text('payment_terms')->nullable();
            $table->unsignedSmallInteger('payment_term_days')->default(30);
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable()->index();
            $table->decimal('total', 14, 2)->default(0);
            // Totals kept up to date by the actions (non-cancelled payments, credit notes).
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('credited_total', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            // "Deposit deduction FAC-..." line of a balance invoice.
            $table->foreignId('deducted_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->text('description');
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 16);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();

            $table->index(['invoice_id', 'position']);
        });

        // A credit note is issued (numbered) as soon as it is created and no longer changes.
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->date('issued_on');
            $table->text('reason');
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });

        // Revenue = receipts: a payment is never deleted, it is cancelled with a reason.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->date('paid_on')->index();
            $table->decimal('amount', 14, 2);
            $table->string('method', 16)->index();
            $table->string('reference')->nullable();
            $table->string('attachment_path')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
