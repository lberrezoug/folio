<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\Cache;

/**
 * Outcome of the restore asked from the settings page. Kept in the cache, whose
 * tables are never part of a backup: the restore does not overwrite it.
 */
class RestoreState
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected const KEY = 'folio:backup:restore';

    private const TTL_SECONDS = 3600;

    /**
     * @return array{state: string, message: string}|null
     */
    public function current(): ?array
    {
        $current = Cache::get(static::KEY);

        return is_array($current) ? ['state' => (string) $current['state'], 'message' => (string) $current['message']] : null;
    }

    public function isPending(): bool
    {
        return ($this->current()['state'] ?? null) === self::PENDING;
    }

    public function set(string $state, string $message = ''): void
    {
        Cache::put(static::KEY, ['state' => $state, 'message' => $message], self::TTL_SECONDS);
    }
}
