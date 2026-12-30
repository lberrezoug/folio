<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Missions\CreateMission;
use App\Enums\MissionStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\MissionException;
use App\Models\Contract;
use App\Models\Mission;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Support\Api\ApiActions;
use App\Support\Api\ApiDeletions;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiRecords;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use App\Support\Api\ApiRevision;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Missions of shared companies, whoever created them: in full, created, changed and deleted, one
 * permission each, under the rules of the panel.
 */
class MissionController extends WriteController
{
    /** What the panel lets change once the mission exists. */
    private const FIELDS = ['title', 'status', 'starts_on', 'planned_end_on', 'ended_on', 'daily_rate'];

    private const NEW_FIELDS = ['external_reference', 'company_id', 'quote_id', 'contract_id', 'contact_id', 'title', 'starts_on', 'planned_end_on', 'daily_rate'];

    public function show(string $mission): JsonResponse
    {
        $found = $this->sharedMission($mission);

        return $found === null ? ApiResponse::notFound() : $this->respond(ApiPayload::missionDetails($found), 200);
    }

    public function store(Request $request, ApiReferences $references, CreateMission $missions, ApiRecords $records): JsonResponse
    {
        $input = ApiInput::read($request, self::NEW_FIELDS);
        $reference = $input->reference('external_reference');
        $values = [
            // Null: the subject of the quote or the title of the contract.
            'title' => $input->optionalLine('title', 255),
            'starts_on' => $input->optionalDate('starts_on'),
            'planned_end_on' => $input->optionalDate('planned_end_on'),
            'daily_rate' => $this->dailyRate($input),
        ];
        $this->checkDates($input, $values['starts_on'], $values['planned_end_on']);
        $company = $this->sharedCompany($input->string('company_id'));

        if ($company === null) {
            return ApiResponse::notFound();
        }

        $contact = $this->contactOf($company, $input);
        $quoteId = $input->optionalLine('quote_id', 36);
        $quote = $quoteId === null ? null : SalesDocument::query()->where('company_id', $company->id)
            ->where('type', SalesDocumentType::Quote->value)->where('public_id', $quoteId)->first()
            ?? $input->invalid('quote_id', 'a quote of this company');
        $contractId = $input->optionalLine('contract_id', 36);
        $contract = $contractId === null ? null : Contract::query()->where('company_id', $company->id)->where('public_id', $contractId)->first()
            ?? $input->invalid('contract_id', 'a contract of this company');

        if ($quote === null && $contract === null) {
            $input->invalid('quote_id', 'given, or contract_id, or both');
        }

        $token = $this->token($request);

        return $references->once(
            ApiReferences::MISSION,
            $reference,
            $token,
            function (string $publicId) use ($company): JsonResponse {
                $mission = Mission::query()->where('public_id', $publicId)->first();

                if ($mission === null) {
                    // The reference of a mission still prepared on a quote.
                    return PreparedMission::query()->where('public_id', $publicId)->exists() ? $this->conflict() : $this->deleted();
                }

                return $mission->company_id === $company->id ? $this->respond(ApiPayload::receipt($mission), 200) : $this->conflict();
            },
            function (string $publicId) use ($token, $missions, $records, $company, $values, $contact, $quote, $contract): JsonResponse {
                try {
                    $mission = $missions->handle($company, [...$values, 'contact_id' => $contact?->id], $quote, $contract);
                } catch (MissionException) {
                    ApiResponse::abort(409, 'invalid_state', 'Folio cannot create this mission: the contract must not be an addendum nor belong to another quote, and the contact of the quote or contract must belong to the company.');
                }

                return $this->respond(ApiPayload::receipt($records->create($token, $publicId, $mission)), 201);
            },
        );
    }

    public function update(Request $request, ApiRecords $records, string $mission): JsonResponse
    {
        $input = ApiInput::read($request, ['revision', ...self::FIELDS]);
        $seen = $input->revision('revision');
        $input->requireOneOf(self::FIELDS);
        $values = $input->present([
            'title' => fn (): string => $input->line('title'),
            'status' => fn (): MissionStatus => MissionStatus::from($input->choice('status', array_column(MissionStatus::cases(), 'value'))),
            'starts_on' => fn (): ?string => $input->optionalDate('starts_on'),
            'planned_end_on' => fn (): ?string => $input->optionalDate('planned_end_on'),
            'ended_on' => fn (): ?string => $input->optionalDate('ended_on'),
            'daily_rate' => fn (): ?string => $this->dailyRate($input),
        ]);
        $found = $this->sharedMission($mission);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $changed = $records->change($this->token($request), $found, $seen, $values, fn (Mission $current) => $this->checkDates(
            $input,
            // With the date kept from the record when only one is sent.
            array_key_exists('starts_on', $values) ? $values['starts_on'] : $current->starts_on?->toDateString(),
            array_key_exists('planned_end_on', $values) ? $values['planned_end_on'] : $current->planned_end_on?->toDateString(),
        ));

        return $this->respond(ApiPayload::receipt($changed), 200);
    }

    public function destroy(Request $request, ApiActions $actions, ApiDeletions $deletions, string $mission): JsonResponse
    {
        $seen = $request->query('revision');

        if (! is_string($seen) || preg_match(ApiRevision::PATTERN, $seen) !== 1) {
            ApiResponse::abort(422, 'invalid_parameter', 'revision must be the revision returned by the API for this record, as a query parameter.');
        }

        $found = $this->sharedMission($mission);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $token = $this->token($request);
        $minutes = $actions->run($token, fn (): int => $deletions->mission($token, $found, $seen));

        return $this->respond(['id' => $found->public_id, 'status' => 'deleted', 'deleted_minutes' => $minutes], 200);
    }

    private function sharedMission(string $publicId): ?Mission
    {
        return Mission::query()->where('public_id', $publicId)->whereHas('company', $this->shared(...))->first();
    }

    private function dailyRate(ApiInput $input): ?string
    {
        $rate = $input->optionalDecimal('daily_rate', 12);

        if ($rate !== null && BigDecimal::of($rate)->isZero()) {
            $input->invalid('daily_rate', 'more than 0');
        }

        return $rate;
    }

    private function checkDates(ApiInput $input, ?string $startsOn, ?string $plannedEndOn): void
    {
        // Same format on both sides: the text order is the date order.
        if ($startsOn !== null && $plannedEndOn !== null && $plannedEndOn < $startsOn) {
            $input->invalid('planned_end_on', 'the same day as starts_on or later');
        }
    }
}
