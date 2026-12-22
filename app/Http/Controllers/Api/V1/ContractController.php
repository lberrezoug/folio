<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Contracts\CreateContract;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\SalesDocumentType;
use App\Exceptions\ContractException;
use App\Models\Contract;
use App\Models\SalesDocument;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiRecords;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Draft contracts (permission contracts:write). The document itself is attached in Folio, where
 * the contract is then issued.
 */
class ContractController extends WriteController
{
    private const FIELDS = ['title', 'starts_on', 'ends_on', 'amount'];

    public function __construct(
        private readonly CreateContract $contracts,
        private readonly ApiRecords $records,
        private readonly ApiReferences $references,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', 'type', 'company_id', 'contact_id', 'quote_id', 'parent_id', ...self::FIELDS]);
        $reference = $input->reference('external_reference');
        $type = ContractType::from($input->choice('type', array_column(ContractType::cases(), 'value')));
        $input->line('title');
        $values = $this->values($input);
        $this->checkDates($input, $values['starts_on'] ?? null, $values['ends_on'] ?? null);
        $company = $this->sharedCompany($input->string('company_id'));

        if ($company === null) {
            return ApiResponse::notFound();
        }

        $contact = $this->contactOf($company, $input);
        $quoteId = $input->optionalLine('quote_id', 36);
        $quote = $quoteId === null ? null : SalesDocument::query()->where('company_id', $company->id)
            ->where('type', SalesDocumentType::Quote->value)->whereNotNull('number')->where('public_id', $quoteId)->first()
            ?? $input->invalid('quote_id', 'an issued quote of this company');
        $parentId = $input->optionalLine('parent_id', 36);
        $parent = $parentId === null ? null : Contract::query()->where('company_id', $company->id)->where('public_id', $parentId)->first()
            ?? $input->invalid('parent_id', 'a contract of this company');

        if (($type === ContractType::Addendum) !== ($parent !== null)) {
            $input->invalid('parent_id', 'given for an addendum, and only then');
        }

        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::CONTRACT,
            $reference,
            $token,
            function (string $publicId) use ($company): JsonResponse {
                $contract = Contract::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $contract->company_id === $company->id ? $this->respond(ApiPayload::receipt($contract), 200) : $this->conflict();
            },
            function (string $publicId) use ($token, $type, $company, $values, $contact, $quote, $parent): JsonResponse {
                try {
                    $contract = $this->contracts->handle($type, $company, [...$values, 'contact_id' => $contact?->id], $quote, $parent);
                } catch (ContractException) {
                    ApiResponse::abort(409, 'invalid_state', 'Folio cannot create this contract: the parent must be issued or signed and not itself an addendum, and the contact of the quote must belong to the company.');
                }

                return $this->respond(ApiPayload::receipt($this->records->create($token, $publicId, $contract)), 201);
            },
        );
    }

    public function update(Request $request, string $contract): JsonResponse
    {
        $input = ApiInput::read($request, ['revision', ...self::FIELDS]);
        $seen = $input->revision('revision');
        $input->requireOneOf(self::FIELDS);
        $values = $this->values($input);
        $found = Contract::query()->where('public_id', $contract)->whereHas('company', $this->shared(...))->first();

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $changed = $this->records->change($this->token($request), $found, $seen, $values, function (Contract $current) use ($input, $values): void {
            if ($current->status !== ContractStatus::Draft) {
                ApiResponse::abort(409, 'invalid_state', 'Only a draft contract can be changed.');
            }

            // With the date kept from the record when only one is sent.
            $this->checkDates(
                $input,
                array_key_exists('starts_on', $values) ? $values['starts_on'] : $current->starts_on?->toDateString(),
                array_key_exists('ends_on', $values) ? $values['ends_on'] : $current->ends_on?->toDateString(),
            );
        });

        return $this->respond(ApiPayload::receipt($changed), 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ApiInput $input): array
    {
        return $input->present([
            'title' => fn (): string => $input->line('title'),
            'starts_on' => fn (): ?string => $input->optionalDate('starts_on'),
            'ends_on' => fn (): ?string => $input->optionalDate('ends_on'),
            'amount' => fn (): ?string => $input->optionalDecimal('amount', 12),
        ]);
    }

    private function checkDates(ApiInput $input, ?string $startsOn, ?string $endsOn): void
    {
        // Same format on both sides: the text order is the date order.
        if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
            $input->invalid('ends_on', 'the same day as starts_on or later');
        }
    }
}
