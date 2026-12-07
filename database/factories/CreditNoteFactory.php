<?php

namespace Database\Factories;

use App\Models\CreditNote;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CreditNote>
 */
class CreditNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'TEST-AV-'.Str::upper(Str::random(8)),
            'invoice_id' => Invoice::factory()->issued()->state(['total' => '100000.00']),
            'issued_on' => now()->toDateString(),
            'reason' => 'Erreur de quantité',
            'amount' => '1000.00',
        ];
    }
}
