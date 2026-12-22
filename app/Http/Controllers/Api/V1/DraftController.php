<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\Api\ApiDrafts;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The write part of the API: drafts only (permission drafts:write). Same visibility as the
 * reads: a record of a company that is not shared does not exist here.
 */
class DraftController extends Controller
{
    private const MAX_LINES = 100;

    private const MAX_TASKS = 100;

    /** First total that no longer fits decimal(14,2). */
    private const TOTAL_LIMIT = '1000000000000';

    public function __construct(private readonly ApiDrafts $drafts, private readonly ApiReferences $references) {}

    public function quote(Request $request): JsonResponse
    {
        $input = ApiInput::read($request, ['company_id', 'subject', 'external_reference', 'lines']);
        $companyId = $input->string('company_id');
        $subject = $input->line('subject');
        $reference = $input->reference('external_reference');
        $lines = $this->lines($input);

        $company = Company::query()->sharedByApi()->where('public_id', $companyId)->first();

        if ($company === null) {
            return ApiResponse::notFound();
        }

        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::QUOTE,
            $reference,
            $token,
            function (string $publicId) use ($company): JsonResponse {
                $quote = SalesDocument::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $quote->company_id === $company->id ? $this->respond(ApiPayload::quote($quote), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::quote($this->drafts->quote($token, $publicId, $company, $subject, $lines)), 201),
        );
    }

    public function mission(Request $request, string $quote): JsonResponse
    {
        $input = ApiInput::read($request, ['title', 'external_reference', 'tasks']);
        $title = $input->line('title');
        $reference = $input->reference('external_reference');
        $tasks = $input->lines('tasks', self::MAX_TASKS);

        $found = SalesDocument::query()->where('type', SalesDocumentType::Quote->value)->where('public_id', $quote)
            ->whereHas('company', $this->shared(...))->first();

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

    /**
     * @return list<array{description: string, quantity: string, unit: string, unit_price: string|null}>
     */
    private function lines(ApiInput $input): array
    {
        $lines = [];
        $total = BigDecimal::zero();

        foreach ($input->items('lines', self::MAX_LINES, ['label', 'description', 'quantity', 'unit', 'unit_price']) as $item) {
            $quantity = $item->decimal('quantity', 8);

            if (BigDecimal::of($quantity)->isZero()) {
                $item->invalid('quantity', 'greater than 0');
            }

            $price = $item->optionalDecimal('unit_price', 12);
            $total = $price === null ? $total : $total->plus(SalesDocumentLine::computeTotal($quantity, $price));
            $lines[] = [
                // One field in Folio, printed with its line breaks.
                'description' => implode("\n", array_filter([$item->line('label'), $item->optionalText('description', 2000)], is_string(...))),
                'quantity' => $quantity,
                'unit' => $item->choice('unit', array_column(ServiceUnit::cases(), 'value')),
                'unit_price' => $price,
            ];
        }

        if ($total->isGreaterThanOrEqualTo(self::TOTAL_LIMIT)) {
            $input->invalid('lines', 'worth less than '.self::TOTAL_LIMIT.' in total');
        }

        return $lines;
    }

    /**
     * @param  Builder<Company>  $company
     */
    private function shared(Builder $company): void
    {
        // The relation includes deleted companies, for the panel: leave them out here.
        $company->whereNull('companies.deleted_at')->sharedByApi();
    }

    private function deleted(): never
    {
        ApiResponse::abort(410, 'draft_deleted', 'The record created with this reference was deleted in Folio. Use a new reference.');
    }

    private function conflict(): JsonResponse
    {
        return ApiResponse::error(409, 'reference_conflict', 'This reference is already used for another company or another quote.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function respond(array $data, int $status): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status);
    }

    private function token(Request $request): ApiToken
    {
        return $request->attributes->get(AuthenticateApiToken::ATTRIBUTE);
    }
}
