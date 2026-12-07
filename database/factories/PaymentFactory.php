<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->issued()->state(['total' => '100000.00']),
            'paid_on' => now()->toDateString(),
            'amount' => '1000.00',
            'method' => PaymentMethod::Transfer,
            'reference' => null,
            'attachment_path' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'cancelled_at' => now(),
            'cancellation_reason' => 'Saisie en double',
        ]);
    }
}
