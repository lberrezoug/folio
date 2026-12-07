<?php

namespace Database\Factories;

use App\Enums\ChecklistPhase;
use App\Models\Mission;
use App\Models\MissionChecklistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MissionChecklistItem>
 */
class MissionChecklistItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'phase' => ChecklistPhase::Launch,
            'position' => 0,
            'label' => fake()->sentence(5),
            'checked_at' => null,
        ];
    }
}
