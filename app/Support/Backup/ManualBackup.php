<?php

namespace App\Support\Backup;

use App\Jobs\RunManualBackup;
use App\Support\Data\ResetState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Spatie\Backup\Config\Config;

/**
 * Backup started from the settings page: one at a time, run by the "backups"
 * queue. Its state lives in the cache and expires after an hour, so that a
 * killed worker never blocks the button for good.
 */
class ManualBackup
{
    // Added by spatie/laravel-backup after its own file name prefix.
    public const PREFIX = 'manual-';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    private const KEY = 'folio:backup:manual';

    private const TTL_SECONDS = 3600;

    /**
     * Queues a backup; false when one is already queued or running.
     */
    public function request(): bool
    {
        if (app(RestoreState::class)->isPending() || app(ResetState::class)->isPending()) {
            return false;
        }

        if ($this->state() === self::FAILED) {
            Cache::forget(self::KEY);
        }

        if (! Cache::add(self::KEY, self::PENDING, self::TTL_SECONDS)) {
            return false;
        }

        RunManualBackup::dispatch();

        return true;
    }

    public function state(): ?string
    {
        $state = Cache::get(self::KEY);

        return is_string($state) ? $state : null;
    }

    /**
     * Runs a backup now, in this process, under the given name prefix.
     */
    public function run(string $prefix): bool
    {
        $nightly = config('backup.backup.temporary_directory');

        // A separate working folder: the nightly backup may run at the same time.
        $this->useTemporaryDirectory(storage_path('app/backup-temp-manual'));

        try {
            return Artisan::call('backup:run', ['--filename' => $prefix.now()->format('Y-m-d-H-i-s').'.zip']) === 0;
        } finally {
            $this->useTemporaryDirectory($nightly);
        }
    }

    private function useTemporaryDirectory(mixed $directory): void
    {
        config(['backup.backup.temporary_directory' => $directory]);

        // spatie/laravel-backup freezes its configuration on first use.
        Config::rebind();
    }

    public function succeeded(): void
    {
        Cache::forget(self::KEY);
    }

    public function failed(): void
    {
        Cache::put(self::KEY, self::FAILED, self::TTL_SECONDS);
    }
}
