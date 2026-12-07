<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiAbility;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Models\ApiRemoval;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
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
 * The read-only API (/api/v1). Records of a company are returned only while the company is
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
        $query = Company::query()->sharedByApi()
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
        return ApiList::respond($request, $this->ofSharedCompanies(Contact::query(), $request), ApiPayload::contact(...));
    }

    public function companyContacts(Request $request, string $company): JsonResponse
    {
        $found = $this->sharedCompany($company);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $query = $this->ofSharedCompanies(Contact::query()->where('company_id', $found->id), $request);

        return ApiList::respond($request, $query, ApiPayload::contact(...));
    }

    public function contracts(Request $request): JsonResponse
    {
        // Numbered contracts only: a draft is not a commitment yet.
        $query = $this->ofSharedCompanies(Contract::query()->whereNotNull('number'), $request);

        return ApiList::respond($request, $query, ApiPayload::contract(...));
    }

    public function missions(Request $request): JsonResponse
    {
        return ApiList::respond($request, $this->ofSharedCompanies(Mission::query(), $request), ApiPayload::mission(...));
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

        // company() includes deleted companies, for the panel: leave them out here.
        $shared = function (Builder $company): void {
            /** @var Builder<Company> $company */
            $company->whereNull('companies.deleted_at')->sharedByApi();
        };

        return $query->with('company')
            ->whereHas('company', $shared)
            ->when($since, fn (Builder $q, CarbonImmutable $date) => $q->where(fn (Builder $changed) => $changed
                ->where($q->getModel()->qualifyColumn('updated_at'), '>=', $date)
                ->orWhereHas('company', fn (Builder $company) => $company->where('api_shared_at', '>=', $date))));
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
