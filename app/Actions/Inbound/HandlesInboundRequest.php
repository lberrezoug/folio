<?php

namespace App\Actions\Inbound;

use App\Enums\InboundRequestStatus;
use App\Enums\InteractionType;
use App\Exceptions\InboundException;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shared steps of the owner's decisions on an inbound request: lock it, check
 * it is still waiting, add it to the contact's history, mark it processed.
 */
trait HandlesInboundRequest
{
    /**
     * @template T
     *
     * @param  callable(InboundRequest): T  $callback
     * @return T
     */
    private function onPending(InboundRequest $request, callable $callback): mixed
    {
        return DB::transaction(function () use ($request, $callback): mixed {
            $locked = InboundRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! $locked->isPending()) {
                throw InboundException::alreadyHandled();
            }

            $result = $callback($locked);
            $request->setRawAttributes($locked->getAttributes(), sync: true);

            return $result;
        });
    }

    private function complete(InboundRequest $request, Contact $contact, User $user): void
    {
        $contact->interactions()->create([
            'occurred_at' => $request->received_at,
            'type' => InteractionType::Email,
            'summary' => ProcessInboundMessage::summary($request),
        ]);

        $request->forceFill([
            'status' => InboundRequestStatus::Processed,
            'contact_id' => $contact->id,
            'company_id' => $contact->company_id,
            'processed_by' => $user->id,
            'processed_at' => CarbonImmutable::now(),
        ])->save();
    }
}
