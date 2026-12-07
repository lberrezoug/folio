<?php

namespace Database\Factories;

use App\Enums\TimeSheetStatus;
use App\Models\Mission;
use App\Models\TimeSheet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeSheet>
 */
class TimeSheetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'year' => 2026,
            'month' => 11,
            'status' => TimeSheetStatus::Draft,
            'total_minutes' => 0,
            'validated_on' => null,
            'validated_by' => null,
            'signed_file_path' => null,
        ];
    }
}
