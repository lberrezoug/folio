<?php

namespace Database\Factories;

use App\Enums\CompanySource;
use App\Enums\LegalForm;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => null,
            'legal_name' => fake()->unique()->company(),
            'legal_form' => fake()->randomElement(LegalForm::cases()),
            'address' => fake()->address(),
            'nif' => fake()->numerify('###############'),
            'rc' => fake()->numerify('##B#######'),
            'nis' => fake()->numerify('###############'),
            'purchase_order_required' => false,
            'proforma_required' => false,
            'purchasing_process' => null,
            'usual_payment_method' => 'Virement',
            'observed_payment_days' => null,
            'source' => fake()->randomElement(CompanySource::cases()),
            'notes' => null,
        ];
    }
}
