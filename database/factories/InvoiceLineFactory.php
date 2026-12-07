<?php

namespace Database\Factories;

use App\Enums\ServiceUnit;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'position' => 0,
            'service_id' => null,
            'deducted_invoice_id' => null,
            'description' => fake()->sentence(3),
            'quantity' => '1',
            'unit' => ServiceUnit::Day,
            'unit_price' => (string) (fake()->numberBetween(20, 150) * 1000),
        ];
    }
}
