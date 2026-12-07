<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\ContractException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\SalesDocument;
use Illuminate\Support\Arr;

/**
 * Creates a draft contract: client, optional contact, quote and parent (for an amendment),
 * title, dates, amount and the document written by the owner (it can be attached later,
 * before issuing).
 */
final class CreateContract
{
    /**
     * @param  array<string, mixed>  $data  title, contact_id, starts_on, ends_on, amount, file_path
     */
    public function handle(
        ContractType $type,
        Company $company,
        array $data = [],
        ?SalesDocument $quote = null,
        ?Contract $parent = null,
    ): Contract {
        $this->assertParent($type, $parent);

        if ($parent !== null && $parent->company_id !== $company->id) {
            throw ContractException::otherCompany(__('actions.subjects.parent_contract'));
        }

        $contactId = $data['contact_id'] ?? $quote?->contact_id;
        $contact = $contactId !== null ? Contact::query()->withTrashed()->find($contactId) : null;

        if ($contactId !== null && $contact?->company_id !== $company->id) {
            throw ContractException::otherCompany(__('actions.subjects.contact'));
        }

        if ($quote !== null && $quote->company_id !== $company->id) {
            throw ContractException::otherCompany(__('actions.subjects.quote'));
        }

        $contract = new Contract(Arr::only($data, ['starts_on', 'ends_on', 'file_path']) + [
            'type' => $type,
            'parent_id' => $parent?->id,
            'company_id' => $company->id,
            'contact_id' => $contactId,
            'sales_document_id' => $quote?->id,
            'title' => filled($data['title'] ?? null) ? $data['title'] : $type->getLabel(),
            'amount' => $data['amount'] ?? $quote?->total,
        ]);
        $contract->status = ContractStatus::Draft;
        $contract->save();

        return $contract;
    }

    private function assertParent(ContractType $type, ?Contract $parent): void
    {
        if ($type !== ContractType::Addendum) {
            if ($parent !== null) {
                throw ContractException::parentOnlyForAddendum();
            }

            return;
        }

        if ($parent === null) {
            throw ContractException::addendumNeedsParent();
        }

        if ($parent->type === ContractType::Addendum || ! in_array($parent->status, [ContractStatus::Issued, ContractStatus::Signed], true)) {
            throw ContractException::parentNotUsable($parent->number ?? __('actions.draft_number'));
        }
    }
}
