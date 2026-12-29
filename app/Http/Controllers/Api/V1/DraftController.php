<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Mission;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Support\Api\ApiDrafts;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Draft quotes and prepared missions (permission drafts:write).
 */
class DraftController extends WriteController
{
    private const MAX_TASKS = 100;

    public function __construct(private readonly ApiDrafts $drafts, private readonly ApiReferences $references) {}

    public function quote(Request $request): JsonResponse
    {
        $input = ApiInput::read($request, self::DOCUMENT_FIELDS);
        $companyId = $input->string('company_id');
        $subject = $input->line('subject');
        $reference = $input->reference('external_reference');
        $lines = $this->lines($input);

        $company = $this->sharedCompany($companyId);

        if ($company === null) {
            return ApiResponse::notFound();
        }

        $contact = $this->contactOf($company, $input);
        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::QUOTE,
            $reference,
            $token,
            function (string $publicId) use ($company): JsonResponse {
                $quote = SalesDocument::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $quote->company_id === $company->id ? $this->respond(ApiPayload::quoteReceipt($quote), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::quoteReceipt($this->drafts->quote($token, $publicId, $company, $contact, $subject, $lines)), 201),
        );
    }

    public function mission(Request $request, string $quote): JsonResponse
    {
        $input = ApiInput::read($request, ['title', 'external_reference', 'tasks']);
        $title = $input->line('title');
        $reference = $input->reference('external_reference');
        $tasks = $input->lines('tasks', self::MAX_TASKS);

        $found = $this->sharedQuote($quote);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::MISSION,
            $reference,
            $token,
            function (string $publicId) use ($found): JsonResponse {
                $mission = PreparedMission::query()->where('public_id', $publicId)->first()
                    ?? Mission::query()->where('public_id', $publicId)->first()
                    ?? $this->deleted();

                return $mission->sales_document_id === $found->id ? $this->respond(ApiPayload::quoteMission($mission), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::quoteMission($this->drafts->mission($token, $publicId, $found, $title, $tasks)), 201),
        );
    }
}
