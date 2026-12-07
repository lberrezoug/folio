<?php

namespace Database\Factories;

use App\Enums\InterventionResult;
use App\Models\InterventionReport;
use App\Models\Mission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterventionReport>
 */
class InterventionReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'intervened_on' => now()->toDateString(),
            'site' => null,
            'arrived_at' => null,
            'left_at' => null,
            'request' => fake()->sentence(),
            'work_done' => fake()->paragraph(),
            'result' => InterventionResult::Resolved,
            'recommendations' => null,
            'billed_minutes' => null,
        ];
    }
}
