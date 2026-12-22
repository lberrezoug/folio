<?php

namespace App\Actions\Missions;

use App\Enums\SalesDocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Models\Mission;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\DB;

/**
 * Turns a mission prepared through the API into a real one, through CreateMission and its
 * rules. Only once the quote is accepted. The preparation is then deleted.
 */
final class CreatePreparedMission
{
    public function __construct(private readonly CreateMission $missions) {}

    /**
     * Null when the preparation is gone: deleted, or already turned into a mission.
     */
    public function handle(PreparedMission $prepared): ?Mission
    {
        return DB::transaction(function () use ($prepared): ?Mission {
            $quote = SalesDocument::query()->lockForUpdate()->findOrFail($prepared->sales_document_id);

            if ($quote->status !== SalesDocumentStatus::Accepted) {
                throw LockedDocumentException::invalidTransition($quote->label(), __('actions.states.accepted_quote'));
            }

            // Read again under the lock: two clicks do not create two missions.
            $current = PreparedMission::query()->lockForUpdate()->find($prepared->id);

            if ($current === null) {
                return null;
            }

            $mission = $this->missions->handle($quote->company, ['title' => $current->title], $quote, prepared: $current);
            $current->delete();

            return $mission;
        });
    }

    /**
     * When the quote has just been accepted. A mission already created by hand is not doubled:
     * the preparation stays on the quote, and the user decides.
     */
    public function afterAcceptance(SalesDocument $quote): void
    {
        $prepared = PreparedMission::query()->where('sales_document_id', $quote->id)->first();

        if ($prepared !== null && ! Mission::query()->where('sales_document_id', $quote->id)->exists()) {
            $this->handle($prepared);
        }
    }
}
