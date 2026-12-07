<?php

namespace Database\Factories;

use App\Models\AcceptanceReport;
use App\Models\Mission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcceptanceReport>
 */
class AcceptanceReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'delivered_on' => now()->subDay()->toDateString(),
            'deliverables' => "Rapport d'audit\nPlan d'action",
            'decision' => null,
            'reserves' => null,
            'reserves_due_on' => null,
            'reserves_lifted_on' => null,
            'refusal_reason' => null,
            'signed_on' => null,
            'signed_file_path' => null,
        ];
    }
}
