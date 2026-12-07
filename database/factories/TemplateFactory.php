<?php

namespace Database\Factories;

use App\Enums\TemplateType;
use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Template>
 */
class TemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => 'fr',
            'activity' => null,
            'key' => fake()->unique()->slug(3),
            'type' => TemplateType::Document,
            'name' => fake()->sentence(3),
            'subject' => null,
            'body' => '<p>'.fake()->sentence().'</p>',
            'version' => 1,
            'is_active' => true,
        ];
    }

    public function email(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => TemplateType::Email,
            'subject' => fake()->sentence(4),
        ]);
    }

    /**
     * Like SaveTemplate on creation: version 1 is recorded.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Template $template): void {
            $template->versions()->create([
                'version' => $template->version,
                'subject' => $template->subject,
                'body' => $template->body,
            ]);
        });
    }
}
