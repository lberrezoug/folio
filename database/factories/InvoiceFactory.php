<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => null,
            'type' => InvoiceType::Standard,
            'number' => null,
            'status' => InvoiceStatus::Draft,
            'company_id' => Company::factory(),
            'contact_id' => null,
            'opportunity_id' => null,
            'quote_id' => null,
            'mission_id' => null,
            'time_sheet_id' => null,
            'subject' => fake()->sentence(4),
            'payment_terms' => null,
            'payment_term_days' => 30,
            'issued_on' => null,
            'due_on' => null,
            'total' => '0.00',
            'paid_total' => '0.00',
            'credited_total' => '0.00',
        ];
    }

    public function deposit(): static
    {
        return $this->state(fn (array $attributes) => ['type' => InvoiceType::Deposit]);
    }

    /**
     * Issued with a dummy number outside the real sequence, after the lines
     * are created (hasLines), which would otherwise be rejected.
     */
    public function issued(): static
    {
        return $this->afterCreating(function (Invoice $invoice): void {
            $invoice->forceFill([
                'number' => 'TEST-'.Str::upper(Str::random(10)),
                'status' => InvoiceStatus::Issued,
                'issued_on' => now()->toDateString(),
                'due_on' => now()->addDays($invoice->payment_term_days)->toDateString(),
                'client_snapshot' => Invoice::clientSnapshotFor($invoice->company, $invoice->contact),
            ])->save();
        });
    }
}
