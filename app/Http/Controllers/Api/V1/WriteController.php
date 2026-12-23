<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiResponse;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Common to the write routes. Same visibility as the reads: a record of a company that is not
 * shared does not exist here.
 */
abstract class WriteController extends Controller
{
    /** Fields of a quote or a plain invoice. */
    protected const DOCUMENT_FIELDS = ['company_id', 'contact_id', 'subject', 'external_reference', 'lines'];

    private const MAX_LINES = 100;

    /** First total that no longer fits decimal(14,2). */
    private const TOTAL_LIMIT = '1000000000000';

    protected function sharedCompany(string $publicId): ?Company
    {
        return Company::query()->sharedByApi()->where('public_id', $publicId)->first();
    }

    /**
     * Optional "contact_id": a contact of the company, not deleted nor anonymised.
     */
    protected function contactOf(Company $company, ApiInput $input): ?Contact
    {
        $publicId = $input->optionalLine('contact_id', 36);

        return $publicId === null ? null : $company->contacts()->where('public_id', $publicId)->whereNull('anonymized_at')->first()
            ?? $input->invalid('contact_id', 'a contact of this company');
    }

    protected function sharedQuote(string $publicId): ?SalesDocument
    {
        return SalesDocument::query()->where('type', SalesDocumentType::Quote->value)->where('public_id', $publicId)
            ->whereHas('company', $this->shared(...))->first();
    }

    /**
     * @param  Builder<Company>  $company
     */
    protected function shared(Builder $company): void
    {
        // The relation includes deleted companies, for the panel: leave them out here.
        $company->whereNull('companies.deleted_at')->sharedByApi();
    }

    /**
     * @return list<array{description: string, quantity: string, unit: string, unit_price: string|null}>
     */
    protected function lines(ApiInput $input): array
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

    protected function deleted(): never
    {
        ApiResponse::abort(410, 'draft_deleted', 'The record created with this reference was deleted in Folio. Use a new reference.');
    }

    protected function conflict(): JsonResponse
    {
        return ApiResponse::error(409, 'reference_conflict', 'This reference is already used for another record.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function respond(array $data, int $status): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status);
    }

    protected function token(Request $request): ApiToken
    {
        return $request->attributes->get(AuthenticateApiToken::ATTRIBUTE);
    }
}
