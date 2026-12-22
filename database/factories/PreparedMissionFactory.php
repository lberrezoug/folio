<?php

namespace Database\Factories;

use App\Models\PreparedMission;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PreparedMission>
 */
class PreparedMissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_document_id' => SalesDocument::factory(),
            'title' => fake()->sentence(4),
            'tasks' => [
                ['id' => (string) Str::uuid(), 'title' => fake()->sentence(3)],
                ['id' => (string) Str::uuid(), 'title' => fake()->sentence(3)],
            ],
            'api_token_name' => 'Test client',
        ];
    }
}
