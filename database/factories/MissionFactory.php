<?php

namespace Database\Factories;

use App\Enums\MissionStatus;
use App\Models\Mission;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Mission attached to a quote (CreateMission rule), of the same company.
 *
 * @extends Factory<Mission>
 */
class MissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_document_id' => SalesDocument::factory(),
            'company_id' => fn (array $attributes) => SalesDocument::query()->findOrFail($attributes['sales_document_id'])->company_id,
            'contact_id' => null,
            'contract_id' => null,
            'title' => fake()->sentence(3),
            'status' => MissionStatus::Planned,
            'starts_on' => null,
            'planned_end_on' => null,
            'ended_on' => null,
            'daily_rate' => null,
        ];
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => ['status' => MissionStatus::InProgress]);
    }

    public function withDailyRate(string $rate = '25000.00'): static
    {
        return $this->state(fn (array $attributes) => ['daily_rate' => $rate]);
    }
}
