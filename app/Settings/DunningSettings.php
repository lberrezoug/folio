<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Dunning schedule for overdue invoices: one level per row (days
 * overdue, kit template, channel "email" or "letter").
 */
class DunningSettings extends Settings
{
    /**
     * `@phpstan-var` and not `@var`: the settings library reads `@var` and does not
     * understand `array{...}` shapes.
     *
     * @phpstan-var list<array{days: int, template_key: string, channel: string}>
     */
    public array $steps;

    public static function group(): string
    {
        return 'dunning';
    }

    /**
     * @return list<array{days: int, template_key: string, channel: string}>
     */
    public function sortedSteps(): array
    {
        $steps = array_map(fn (array $step): array => [
            'days' => (int) $step['days'],
            'template_key' => (string) $step['template_key'],
            'channel' => (string) $step['channel'],
        ], $this->steps);
        usort($steps, fn (array $a, array $b): int => $a['days'] <=> $b['days']);

        return $steps;
    }
}
