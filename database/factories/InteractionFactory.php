<?php

namespace Database\Factories;

use App\Enums\InteractionType;
use App\Models\Contact;
use App\Models\Interaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Interaction>
 */
class InteractionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'occurred_at' => fake()->dateTimeBetween('-3 months'),
            'type' => fake()->randomElement(InteractionType::cases()),
            'summary' => fake()->sentence(12),
        ];
    }

    /**
     * A meeting with structured minutes.
     */
    public function withMinutes(): static
    {
        return $this->state(fn (): array => [
            'type' => InteractionType::Meeting,
            'minutes' => [
                'context' => 'Network of 40 workstations, frequent outages',
                'need' => 'Make the network reliable',
                'goal' => 'No outage before the end of October',
                'constraints' => 'Tight budget',
                'next_step' => 'Proposal sent on 20/09',
                'participants' => [['name' => 'Amine Haddad', 'role' => 'CIO'], ['name' => 'Leila Benali']],
                'decisions' => [['text' => 'Network audit approved']],
                'actions' => [['what' => 'Send the proposal', 'owner' => 'Me', 'due_on' => '2026-09-20']],
            ],
        ]);
    }
}
