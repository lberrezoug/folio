<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Models\Contract;
use App\Support\DocumentNumberer;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an issued contract with a reason. It is never deleted: its number
 * stays assigned and it can always be viewed.
 */
final class CancelContract
{
    public function handle(Contract $contract, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ContractException::missingReason();
        }

        DB::transaction(function () use ($contract, $reason): void {
            $current = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($current->status !== ContractStatus::Issued) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.issued_m'));
            }

            $current->forceFill([
                'status' => ContractStatus::Cancelled,
                'cancellation_reason' => $reason,
            ])->save();

            $contract->setRawAttributes($current->getAttributes(), sync: true);
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }
}
