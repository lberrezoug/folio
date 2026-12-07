<?php

namespace App\Documents\Blocks;

/**
 * Canonical form of a block list: `[['type' => key, 'data' => [...]], ...]`, without
 * empty fields. The edit form fills missing fields with null or false;
 * without this form, a simple save would look like a modification.
 */
final class BlockList
{
    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function normalize(mixed $blocks): array
    {
        $normalized = [];

        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || $block['type'] === '') {
                continue;
            }

            /** @var array<string, mixed> $data */
            $data = self::prune(is_array($block['data'] ?? null) ? $block['data'] : []);
            $normalized[] = ['type' => $block['type'], 'data' => $data];
        }

        return $normalized;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function prune(array $values): array
    {
        $pruned = [];

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $value = self::prune($value);
                // Lists (repeated fields) are renumbered: their edit keys do not matter.
                $value = array_is_list($value) || self::hasGeneratedKeys($value) ? array_values($value) : $value;
            }

            if ($value === null || $value === '' || $value === false || $value === []) {
                continue;
            }

            $pruned[$key] = $value;
        }

        return $pruned;
    }

    /**
     * Filament repeated fields are indexed by identifiers (UUID) during editing.
     *
     * @param  array<mixed>  $values
     */
    private static function hasGeneratedKeys(array $values): bool
    {
        foreach ($values as $key => $value) {
            if (! is_array($value) || ! is_string($key) || strlen($key) < 20) {
                return false;
            }
        }

        return $values !== [];
    }
}
