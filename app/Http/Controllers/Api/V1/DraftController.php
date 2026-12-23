<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TaskStatus;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Support\Api\ApiDrafts;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Draft quotes, prepared missions and task states (permission drafts:write).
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

    public function task(Request $request, string $task): JsonResponse
    {
        $status = TaskStatus::from(ApiInput::read($request, ['status'])->choice('status', array_column(TaskStatus::cases(), 'value')));

        if (! Str::isUuid($task)) {
            return ApiResponse::notFound();
        }

        $found = MissionTask::query()->where('public_id', $task)
            ->whereHas('mission.company', $this->shared(...))->first();

        if ($found !== null) {
            return $this->respond(ApiPayload::task($this->drafts->taskStatus($this->token($request), $found, $status)), 200);
        }

        // Identifier given out by a preparation: the task exists only with its mission.
        $waiting = PreparedMission::query()->where('tasks', 'like', '%'.Str::lower($task).'%')
            ->whereHas('quote.company', $this->shared(...))->exists();

        return $waiting
            ? ApiResponse::error(409, 'invalid_state', 'The mission is not created yet: its quote is not accepted.')
            : ApiResponse::notFound();
    }
}
