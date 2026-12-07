<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Models\Contract;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records the signed version (already stored on the private disk): "issued"
 * becomes "signed", and the contract no longer changes at all.
 */
final class UploadSignedContract
{
    public function handle(Contract $contract, string $path, CarbonImmutable $signedOn): void
    {
        DB::transaction(function () use ($contract, $path, $signedOn): void {
            $current = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($current->status !== ContractStatus::Issued) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.issued_m'));
            }

            if ($signedOn->isAfter(CarbonImmutable::today())) {
                throw ContractException::futureSignature();
            }

            $current->forceFill([
                'status' => ContractStatus::Signed,
                'signed_on' => $signedOn,
                'signed_file_path' => $path,
            ])->save();

            $contract->setRawAttributes($current->getAttributes(), sync: true);
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }
}
