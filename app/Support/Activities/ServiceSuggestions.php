<?php

namespace App\Support\Activities;

use App\Enums\ServiceUnit;
use App\Models\Service;
use App\Support\Locales;

/**
 * Services suggested in the Catalogue for the declared activities
 * (resources/templates/kit/services.php). Created without a price and inactive: the owner
 * sets the price, then activates them. A service whose name already exists is not suggested.
 */
final class ServiceSuggestions
{
    /**
     * @param  list<string>  $codes  declared activities
     * @return list<array{id: string, scope: string, unit: ServiceUnit, name: array<string, string>}>
     */
    public function for(array $codes): array
    {
        $existing = array_map(fn (string $name): string => mb_strtolower(trim($name)), Service::query()->pluck('name')->all());
        $default = Locales::forClient();
        $suggestions = [];

        foreach ($this->all() as $index => $entry) {
            $name = $entry['name'][$default] ?? reset($entry['name']);

            if (! ActivityCatalog::covers($entry['scope'], $codes) || in_array(mb_strtolower($name), $existing, true)) {
                continue;
            }

            $suggestions[] = ['id' => (string) $index, 'scope' => $entry['scope'], 'unit' => ServiceUnit::from($entry['unit']), 'name' => $entry['name']];
        }

        return $suggestions;
    }

    /**
     * @param  list<string>  $codes
     * @param  list<string>  $ids  suggestions to create (ids from for())
     */
    public function create(array $codes, array $ids): int
    {
        $default = Locales::forClient();
        $created = 0;

        foreach ($this->for($codes) as $suggestion) {
            if (! in_array($suggestion['id'], $ids, true)) {
                continue;
            }

            $translations = [];

            foreach ($suggestion['name'] as $locale => $name) {
                if ($locale !== $default && Locales::isSupported($locale)) {
                    $translations[$locale] = ['name' => $name, 'description' => null];
                }
            }

            Service::query()->create([
                'name' => $suggestion['name'][$default] ?? reset($suggestion['name']),
                'unit' => $suggestion['unit'],
                'unit_price' => '0',
                'is_active' => false,
                'translations' => $translations === [] ? null : $translations,
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * @return list<array{scope: string, unit: string, name: array<string, string>}>
     */
    private function all(): array
    {
        /** @var list<array{scope: string, unit: string, name: array<string, string>}> $entries */
        $entries = require resource_path('templates/kit/services.php');

        return $entries;
    }
}
