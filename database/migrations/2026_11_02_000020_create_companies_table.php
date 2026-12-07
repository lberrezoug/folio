<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name')->index();
            $table->string('legal_form', 20)->nullable();
            $table->text('address')->nullable();
            // Encrypted fields (`encrypted` cast): text, no index or search.
            $table->text('nif')->nullable();
            $table->string('rc', 50)->nullable();
            $table->string('nis', 50)->nullable();
            $table->boolean('purchase_order_required')->default(false);
            $table->boolean('proforma_required')->default(false);
            $table->text('purchasing_process')->nullable();
            $table->string('usual_payment_method', 100)->nullable();
            $table->unsignedSmallInteger('observed_payment_days')->nullable();
            $table->string('source', 30)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->index();
            $table->string('job_title', 150)->nullable();
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->boolean('is_signatory')->default(false);
            $table->boolean('is_billing_contact')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->dateTime('occurred_at')->index();
            $table->string('type', 20);
            $table->text('summary');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactions');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('companies');
    }
};
