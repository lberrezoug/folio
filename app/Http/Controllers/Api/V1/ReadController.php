<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiAbility;
use App\Enums\SalesDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Models\ApiRemoval;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\Payment;
use App\Models\SalesDocument;
use App\Settings\ApiSettings;
use App\Support\Api\ApiList;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiResponse;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The read part of the API (/api/v1). Records of a company are returned only while the company is
 * shared (Company::scopeSharedByApi) and not deleted.
 */
class ReadController extends Controller
{
    public function status(Request $request, ApiSettings $settings): JsonResponse
    {
        $token = $this->token($request);

        return new JsonResponse(['data' => [
            'api_version' => 'v1',
            'server_time' => now()->format(DateTimeInterface::ATOM),
            'dataset_id' => $settings->dataset_id,
            'permissions' => $token->abilities,
            'token_expires_at' => $token->expires_at->format(DateTimeInterface::ATOM),
            // The address Folio sees: lets the caller check an address restriction and the proxy setup.
            'client_ip' => $request->ip(),
        ]]);
    }

    public function companies(Request $request): JsonResponse
    {
        $since = ApiList::since($request);
        $query = Company::query()->with('apiReference')->sharedByApi()
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where(fn (Builder $changed) => $changed
                ->where('updated_at', '>=', $date)->orWhere('api_shared_at', '>=', $date)));

        return ApiList::respond($request, $query, ApiPayload::company(...));
    }

    public function company(string $company): JsonResponse
    {
        $found = $this->sharedCompany($company);

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::company($found)]);
    }

    public function contacts(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofSharedCompanies(Contact::query()->with('apiReference'), $request), ApiPayload::contact(...));
    }

    public function companyContacts(Request $request, string $company): JsonResponse
    {
        $found = $this->sharedCompany($company);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $query = $this->ofSharedCompanies(Contact::query()->with('apiReference')->where('company_id', $found->id), $request);

        return ApiList::respond($request, $query, ApiPayload::contact(...));
    }

    public function contracts(Request $request): JsonResponse
    {
        // Numbered contracts only: a draft is not a commitment yet.
        $query = $this->ofSharedCompanies(Contract::query()->with('apiReference')->whereNotNull('number'), $request);

        return ApiList::respond($request, $query, ApiPayload::contract(...));
    }

    public function missions(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofSharedCompanies(Mission::query()->with('apiReference'), $request), ApiPayload::mission(...));
    }

    public function mission(string $mission): JsonResponse
    {
        $found = $this->sharedMission($mission);

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::mission($found)]);
    }

    public function missionTasks(Request $request, string $mission): JsonResponse
    {
        $found = $this->sharedMission($mission);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $since = ApiList::since($request);
        $query = MissionTask::query()->with(['mission', 'apiReference'])->where('mission_id', $found->id)
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where('updated_at', '>=', $date));

        return ApiList::respond($request, $query, ApiPayload::task(...));
    }

    public function quotes(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofSharedCompanies($this->quoteQuery(), $request), ApiPayload::quote(...));
    }

    public function quote(string $quote): JsonResponse
    {
        $found = $this->quoteQuery()->where('public_id', $quote)->whereHas('company', $this->shared(...))->first();

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::quoteDetails($found)]);
    }

    public function invoices(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofSharedCompanies($this->invoiceQuery(), $request), ApiPayload::invoice(...));
    }

    public function invoice(string $invoice): JsonResponse
    {
        $found = $this->invoiceQuery()->where('public_id', $invoice)->whereHas('company', $this->shared(...))->first();

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::invoiceDetails($found)]);
    }

    public function companyDetails(string $company): JsonResponse
    {
        $found = $this->sharedCompany($company);

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::companyDetails($found)]);
    }

    public function contactDetails(string $contact): JsonResponse
    {
        $found = Contact::query()->where('public_id', $contact)->whereHas('company', $this->shared(...))->first();

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::contactDetails($found)]);
    }

    /**
     * One contract, draft included.
     */
    public function contract(string $contract): JsonResponse
    {
        $found = Contract::query()->where('public_id', $contract)->whereHas('company', $this->shared(...))->first();

        return $found === null ? ApiResponse::notFound() : new JsonResponse(['data' => ApiPayload::contractDetails($found)]);
    }

    public function payments(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofInvoices(Payment::query()->with('apiReference'), $request), ApiPayload::payment(...));
    }

    public function creditNotes(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofInvoices(CreditNote::query(), $request), ApiPayload::creditNote(...));
    }

    public function deletions(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $types = array_merge(['company'], ...array_map(
            fn (ApiAbility $ability): array => $token->can($ability) ? $ability->removalTypes() : [],
            ApiAbility::cases(),
        ));
        $since = ApiList::since($request);
        $query = ApiRemoval::query()->whereIn('type', $types)
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where('removed_at', '>=', $date));

        return ApiList::respond($request, $query, ApiPayload::removal(...));
    }

    /**
     * Records of shared companies. "updated_since" also returns the records of a company that
     * started being shared after that date: the client has never seen them.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ofSharedCompanies(Builder $query, Request $request): Builder
    {
        $since = ApiList::since($request);

        $shared = function (Builder $company): void {
            /** @var Builder<Company> $company */
            $this->shared($company);
        };

        return $query->with('company')
            ->whereHas('company', $shared)
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where(fn (Builder $changed) => $changed
                ->where($q->getModel()->qualifyColumn('updated_at'), '>=', $date)
                ->orWhereHas('company', fn (Builder $company) => $company->where('api_shared_at', '>=', $date))));
    }

    /**
     * company() includes deleted companies, for the panel: leave them out here.
     *
     * @param  Builder<Company>  $company
     */
    private function shared(Builder $company): void
    {
        $company->whereNull('companies.deleted_at')->sharedByApi();
    }

    /**
     * Quotes, drafts included; never proformas.
     *
     * @return Builder<SalesDocument>
     */
    private function quoteQuery(): Builder
    {
        return SalesDocument::query()->where('type', SalesDocumentType::Quote->value)
            ->with(['apiReference', 'company', 'contact', 'missions', 'preparedMission']);
    }

    /**
     * @return Builder<Invoice>
     */
    private function invoiceQuery(): Builder
    {
        return Invoice::query()->with(['apiReference', 'company', 'contact', 'mission', 'quote']);
    }

    private function sharedMission(string $publicId): ?Mission
    {
        return Mission::query()->where('public_id', $publicId)->whereHas('company', $this->shared(...))->first();
    }

    /**
     * Payments or credit notes of the invoices of shared companies, or of one invoice.
     *
     * @template TModel of Payment|CreditNote
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ofInvoices(Builder $query, Request $request): Builder
    {
        $since = ApiList::since($request);
        $invoice = ApiList::identifier($request, 'invoice_id');

        // Without the scope of the relation, which includes deleted companies.
        $invoices = Invoice::query()->whereHas('company', $this->shared(...))
            ->when($invoice, fn (Builder $q, string $id) => $q->where('public_id', $id));
        $newlyShared = fn (CarbonImmutable $date): Builder => Invoice::query()->whereHas('company', fn (Builder $company) => $company->where('api_shared_at', '>=', $date));

        return $query->with('invoice')->whereIn('invoice_id', $invoices->select('id'))
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where(fn (Builder $changed) => $changed
                ->where('updated_at', '>=', $date)->orWhereIn('invoice_id', $newlyShared($date)->select('id'))));
    }

    private function sharedCompany(string $publicId): ?Company
    {
        return Company::query()->sharedByApi()->where('public_id', $publicId)->first();
    }

    private function token(Request $request): ApiToken
    {
        return $request->attributes->get(AuthenticateApiToken::ATTRIBUTE);
    }
}
