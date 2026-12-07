<?php

namespace App\Jobs;

use App\Support\Data\DataReset;
use App\Support\Data\ResetState;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Data reset asked from the settings page, on the "backups" queue (it starts
 * with a backup).
 */
class RunDataReset implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public bool $catalogue, public string $requestedBy)
    {
        $this->onConnection('backups')->onQueue('backups');
    }

    public function handle(DataReset $reset, ResetState $state): void
    {
        try {
            $reset->run($this->catalogue, $this->requestedBy);
            $state->set(ResetState::DONE);
        } catch (Throwable $exception) {
            report($exception);
            $state->set(ResetState::FAILED, $exception->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(ResetState::class)->set(ResetState::FAILED, __('data.reset.interrupted'));
    }
}
