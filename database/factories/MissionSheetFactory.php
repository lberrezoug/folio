<?php

namespace Database\Factories;

use App\Enums\MissionSheetKind;
use App\Models\Mission;
use App\Models\MissionSheet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MissionSheet>
 */
class MissionSheetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mission_id' => Mission::factory(),
            'kind' => MissionSheetKind::Kickoff,
            'data' => [],
            'issued_on' => null,
            'signed_file_path' => null,
        ];
    }

    public function kickoff(): static
    {
        return $this->state(fn (): array => [
            'kind' => MissionSheetKind::Kickoff,
            'data' => [
                'main_contact' => 'Main contact, 0555 00 00 00',
                'decision_maker' => 'Decision maker',
                'operational_contact' => 'Operational contact',
                'access_provided' => 'VPN account, building badge',
                'start_date' => '2026-06-20',
                'planned_delivery_date' => '2026-07-20',
                'weekly_update' => 'Thursday 10:00',
            ],
        ]);
    }

    public function delivery(): static
    {
        return $this->state(fn (): array => [
            'kind' => MissionSheetKind::Delivery,
            'data' => [
                'delivered_on' => '2026-06-14',
                'recipient' => 'Client contact',
                'deliverables' => [['label' => 'Audit report'], ['label' => 'Action plan']],
                'review_on' => '2026-06-20',
                'acceptance_days' => 5,
            ],
        ]);
    }

    public function closing(): static
    {
        return $this->state(fn (): array => [
            'kind' => MissionSheetKind::Closing,
            'data' => [
                'closed_on' => '2026-07-25',
                'access_revoked' => true,
                'data_deleted' => true,
                'documents_handed' => true,
                'review_held' => false,
                'followup_sent' => false,
            ],
        ]);
    }

    public function issued(): static
    {
        return $this->state(fn (): array => ['issued_on' => '2026-06-15']);
    }
}
