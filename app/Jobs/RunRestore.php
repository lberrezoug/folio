<?php

namespace App\Jobs;

use App\Support\Backup\Restorer;
use App\Support\Backup\RestoreState;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SensitiveParameter;
use Throwable;

/**
 * Restore asked from the settings page, on the "backups" queue.
 */
class RunRestore implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = Restorer::TIMEOUT;

    /** The old secrets of another installation travel encrypted in the queue. */
    public function __construct(
        public string $archive,
        public string $requestedBy,
        #[SensitiveParameter] public ?string $password = null,
        #[SensitiveParameter] public ?string $oldKey = null,
    ) {
        $this->onConnection('backups')->onQueue('backups');
    }

    public function handle(Restorer $restorer, RestoreState $state): void
    {
        try {
            $restorer->restore($this->archive, $this->requestedBy, $this->password, $this->oldKey);
            $state->set(RestoreState::DONE);
        } catch (Throwable $exception) {
            report($exception);
            $state->set(RestoreState::FAILED, $exception->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(RestoreState::class)->set(RestoreState::FAILED, __('backups.restore.interrupted'));
    }
}
