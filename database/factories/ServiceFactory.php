<?php

namespace Database\Factories;

use App\Enums\ServiceUnit;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'description' => null,
            'unit' => fake()->randomElement(ServiceUnit::cases()),
            'unit_price' => (string) (fake()->numberBetween(20, 500) * 1000),
            'is_active' => true,
            'translations' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
