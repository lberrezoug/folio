<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'contact_id' => null,
            'pipeline_stage_id' => fn () => PipelineStage::query()->orderBy('sort_order')->value('id')
                ?? PipelineStage::factory()->create()->id,
            'title' => fake()->sentence(4),
            'estimated_amount' => fake()->numberBetween(50, 2000) * 1000,
            'probability' => fake()->randomElement([10, 25, 50, 75]),
            'next_action' => null,
            'next_action_date' => null,
        ];
    }

    public function inStage(string $name): static
    {
        return $this->state(fn (array $attributes) => [
            'pipeline_stage_id' => PipelineStage::query()->where('name', $name)->value('id'),
        ]);
    }
}
