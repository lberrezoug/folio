<?php

namespace Database\Factories;

use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Models\DunningDraft;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DunningDraft>
 */
class DunningDraftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->issued(),
            'step_days' => 1,
            'channel' => DunningChannel::Email,
            'template_key' => 'relance-1-j1',
            'recipient' => 'client@example.test',
            'subject' => 'Relance de facture',
            'body' => 'Bonjour, votre facture est échue.',
            'status' => DunningDraftStatus::Draft,
            'generated_on' => now()->toDateString(),
            'sent_at' => null,
        ];
    }
}
