<?php

namespace App\Jobs;

use App\Support\Backup\ManualBackup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Same backup as the nightly one, under a "manual" file name. Runs on its own
 * queue: it may last longer than the delay after which the default queue hands
 * a job out again, and must not hold back e-mails.
 */
class RunManualBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct()
    {
        $this->onConnection('backups')->onQueue('backups');
    }

    public function handle(ManualBackup $backup): void
    {
        // A failure is already reported and sent by e-mail by the command.
        $backup->run(ManualBackup::PREFIX) ? $backup->succeeded() : $backup->failed();
    }

    public function failed(?Throwable $exception): void
    {
        app(ManualBackup::class)->failed();
    }
}
