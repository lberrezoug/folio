<?php

namespace App\Actions\Documents;

use App\Enums\DocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Models\Document;
use App\Support\DocumentNumberer;
use Illuminate\Support\Facades\DB;

/**
 * Reopens a finalized document to prepare the next version. The draft restarts from the
 * blocks of the latest version; that version and its PDF stay intact. The new version
 * (v2, v3...) is born at the next finalization.
 */
final class ReviseDocument
{
    /**
     * @throws LockedDocumentException
     */
    public function handle(Document $document): Document
    {
        DB::transaction(function () use ($document): void {
            $locked = Document::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status !== DocumentStatus::Finalized) {
                throw LockedDocumentException::invalidTransition($locked->label(), __('actions.states.finalized'));
            }

            $locked->forceFill(['status' => DocumentStatus::Draft])->save();
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);

        return $document->refresh();
    }
}
