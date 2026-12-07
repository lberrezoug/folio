<?php

namespace App\Actions\Dunning;

use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Enums\InteractionType;
use App\Exceptions\DunningException;
use App\Models\DunningDraft;
use App\Models\Interaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Formal notice posted by registered mail by the owner: we keep a record.
 * The "Autre" interaction type is used, since no "courrier" type exists.
 */
final class MarkDunningPosted
{
    public function handle(DunningDraft $draft): void
    {
        if ($draft->channel !== DunningChannel::Letter) {
            throw DunningException::notALetter();
        }

        DB::transaction(function () use ($draft): void {
            $locked = DunningDraft::query()->lockForUpdate()->with('invoice')->findOrFail($draft->id);

            if (! $locked->isPending()) {
                throw DunningException::alreadyHandled();
            }

            if (! $locked->invoice->remaining()->isPositive()) {
                throw DunningException::invoiceSettled();
            }

            if ($locked->invoice->contact_id !== null) {
                Interaction::query()->create([
                    'contact_id' => $locked->invoice->contact_id,
                    'occurred_at' => CarbonImmutable::now(),
                    'type' => InteractionType::Other,
                    'summary' => "Mise en demeure postée : facture {$locked->invoice->number}",
                ]);
            }

            $locked->forceFill(['status' => DunningDraftStatus::Sent, 'sent_at' => CarbonImmutable::now()])->save();
        });
    }
}
