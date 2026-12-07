<?php

namespace Database\Factories;

use App\Models\Mission;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'mission_task_id' => null,
            'worked_on' => now()->toDateString(),
            'minutes' => 240,
            'description' => fake()->sentence(),
            'time_sheet_id' => null,
        ];
    }
}
