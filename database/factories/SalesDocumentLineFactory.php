<?php

namespace Database\Factories;

use App\Enums\ServiceUnit;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesDocumentLine>
 */
class SalesDocumentLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_document_id' => SalesDocument::factory(),
            'position' => 0,
            'service_id' => null,
            'description' => fake()->sentence(3),
            'quantity' => '1',
            'unit' => ServiceUnit::Day,
            'unit_price' => (string) (fake()->numberBetween(20, 150) * 1000),
        ];
    }
}
