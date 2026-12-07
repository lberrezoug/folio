<?php

namespace Database\Factories;

use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Models\InboundRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InboundRequest>
 */
class InboundRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'message_hash' => hash('sha256', fake()->uuid()),
            'source' => InboundSource::Form,
            'status' => InboundRequestStatus::New,
            'received_at' => now(),
            'from_name' => fake()->name(),
            'from_email' => fake()->safeEmail(),
            'phone' => null,
            'subject' => 'Demande de contact',
            'deadline' => null,
            'body' => fake()->paragraph(),
            'suggested_contact_id' => null,
        ];
    }
}
