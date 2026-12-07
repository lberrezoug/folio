<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Models\Mission;
use App\Models\MissionTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MissionTask>
 */
class MissionTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'title' => fake()->sentence(4),
            'status' => TaskStatus::Todo,
            'due_on' => null,
            'done_on' => null,
            'position' => 0,
        ];
    }

    public function done(string $on): static
    {
        return $this->state(fn (array $attributes) => ['status' => TaskStatus::Done, 'done_on' => $on]);
    }
}
