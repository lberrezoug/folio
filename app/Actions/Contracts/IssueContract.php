<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\NumberedDocument;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Models\Contract;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issuing a draft: number, date, status "issued". Contracts and NDAs
 * share the CTR-YYYY-NNN counter; an amendment carries the number of its
 * parent contract followed by -A1, -A2... The "number to be assigned" text in the body
 * is replaced by the real number (text substitution, not Twig).
 */
final class IssueContract
{
    public function __construct(private readonly DocumentNumberer $numberer) {}

    public function handle(Contract $contract): void
    {
        // Counter row created outside the transaction: see DocumentNumberer::prepare().
        // An amendment reuses its parent's number, without a counter.
        if ($contract->type !== ContractType::Addendum) {
            $this->numberer->prepare(NumberedDocument::Contract);
        }

        DB::transaction(function () use ($contract): void {
            $current = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($current->status !== ContractStatus::Draft) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.draft'));
            }

            if (blank($current->file_path)) {
                throw ContractException::documentMissing();
            }

            $number = $current->type === ContractType::Addendum
                ? $this->addendumNumber($current)
                : $this->numberer->next(NumberedDocument::Contract);

            $current->forceFill([
                'number' => $number,
                'status' => ContractStatus::Issued,
                'locale' => $current->documentLocale(),
                'issued_on' => CarbonImmutable::today(),
            ])->save();

            $contract->setRawAttributes($current->getAttributes(), sync: true);
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }

    /**
     * The parent is locked before counting: two simultaneous amendments
     * queue up there instead of counting the same value. Cancelled
     * amendments keep their number, so they count.
     */
    private function addendumNumber(Contract $addendum): string
    {
        $parent = Contract::query()->lockForUpdate()->findOrFail($addendum->parent_id);

        if (! in_array($parent->status, [ContractStatus::Issued, ContractStatus::Signed], true)) {
            throw ContractException::parentNotUsable($parent->number ?? __('actions.draft_number'));
        }

        $issued = Contract::query()->where('parent_id', $parent->id)->whereNotNull('number')->count();

        return "{$parent->number}-A".($issued + 1);
    }
}
