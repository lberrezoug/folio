<?php

namespace App\Actions\Sales;

use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issuing a draft: number (DEV-/PRO-), date, validity end, status
 * "sent". Every line needs a price. A quote advances its opportunity to "proposal sent".
 */
final class IssueSalesDocument
{
    public function __construct(private readonly DocumentNumberer $numberer) {}

    public function handle(SalesDocument $document): void
    {
        // Counter row created outside the transaction: see DocumentNumberer::prepare().
        $this->numberer->prepare($document->type->numbered());

        DB::transaction(function () use ($document): void {
            $current = SalesDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($current->status !== SalesDocumentStatus::Draft) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.draft'));
            }

            if ($current->hasMissingPrice()) {
                throw LockedDocumentException::missingPrice($current->label());
            }

            $today = CarbonImmutable::today();

            $document->forceFill([
                'number' => $this->numberer->next($document->type->numbered()),
                'status' => SalesDocumentStatus::Sent,
                'locale' => $document->documentLocale(),
                'issued_on' => $today,
                'valid_until' => $today->addDays($document->validity_days),
            ])->save();

            if ($document->type === SalesDocumentType::Quote) {
                $document->opportunity?->advanceTo(PipelineStage::proposalSent());
            }
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }
}
