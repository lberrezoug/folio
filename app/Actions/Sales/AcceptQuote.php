<?php

namespace App\Actions\Sales;

use App\Actions\Missions\CreatePreparedMission;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\DB;

/**
 * Filing of the signed quote: the quote becomes "accepted" and its opportunity "signed".
 * An expired quote can still be accepted (late signature). A mission prepared through the API is
 * created at the same time: both succeed, or neither.
 */
final class AcceptQuote
{
    public function __construct(private readonly CreatePreparedMission $preparedMission) {}

    /**
     * @param  string  $signedFilePath  path of the scan on the private disk.
     */
    public function handle(SalesDocument $quote, string $signedFilePath): void
    {
        DB::transaction(function () use ($quote, $signedFilePath): void {
            $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

            $acceptable = [SalesDocumentStatus::Sent, SalesDocumentStatus::Expired];

            if ($current->type !== SalesDocumentType::Quote || ! in_array($current->status, $acceptable, true)) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.sent_quote'));
            }

            $quote->forceFill([
                'status' => SalesDocumentStatus::Accepted,
                'accepted_at' => now(),
                'signed_file_path' => $signedFilePath,
            ])->save();

            $quote->opportunity?->advanceTo(PipelineStage::signed());
            $this->preparedMission->afterAcceptance($quote);
        });
    }
}
