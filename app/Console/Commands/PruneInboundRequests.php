<?php

namespace App\Console\Commands;

use App\Enums\InboundRequestStatus;
use App\Models\InboundRequest;
use Illuminate\Console\Command;

class PruneInboundRequests extends Command
{
    protected $signature = 'folio:inbound:prune';

    protected $description = 'Delete processed, ignored, spam or automatic inbound requests after 30 days, and unprocessed ones after 90 (law 18-07)';

    public function handle(): int
    {
        $deleted = InboundRequest::query()
            ->where(fn ($query) => $query
                ->where(fn ($done) => $done->whereIn('status', InboundRequestStatus::DISPOSABLE)
                    ->where('received_at', '<', now()->subDays(InboundRequest::RETENTION_DAYS)))
                ->orWhere(fn ($pending) => $pending->where('status', InboundRequestStatus::New)
                    ->where('received_at', '<', now()->subDays(InboundRequest::PENDING_RETENTION_DAYS))))
            ->delete();

        $this->info(__('console.prune_inbound_requests.deleted', ['count' => $deleted]));

        return self::SUCCESS;
    }
}
