<?php

namespace Database\Factories;

use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use App\Support\Layouts\Free\FreeStarters;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentLayout>
 */
class DocumentLayoutFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'base_style' => LayoutStyle::Classic,
            'options' => [],
            'free_design' => null,
        ];
    }

    public function free(): static
    {
        return $this->state(fn (): array => [
            'base_style' => LayoutStyle::Free,
            'free_design' => FreeStarters::blank()->toArray(),
        ]);
    }
}
