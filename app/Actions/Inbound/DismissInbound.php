<?php

namespace App\Actions\Inbound;

use App\Enums\InboundRequestStatus;
use App\Models\InboundRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Ignored or spam: kept 30 days, then deleted (folio:inbound:prune). */
final class DismissInbound
{
    use HandlesInboundRequest;

    public function handle(InboundRequest $request, InboundRequestStatus $status, User $user): void
    {
        if (! in_array($status, [InboundRequestStatus::Ignored, InboundRequestStatus::Spam], true)) {
            throw new InvalidArgumentException('Only Ignored or Spam.');
        }

        $this->onPending($request, function (InboundRequest $locked) use ($status, $user): void {
            $locked->forceFill([
                'status' => $status,
                'processed_by' => $user->id,
                'processed_at' => CarbonImmutable::now(),
            ])->save();
        });
    }
}
