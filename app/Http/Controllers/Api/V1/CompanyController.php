<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiSharing;
use App\Enums\LegalForm;
use App\Models\Company;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiRecords;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Companies (permission companies:write). Neither the notes nor the sharing choice can be
 * written: the second is the owner's decision.
 */
class CompanyController extends WriteController
{
    private const FIELDS = ['legal_name', 'legal_form', 'address', 'nif', 'rc', 'nis', 'locale'];

    public function __construct(private readonly ApiRecords $records, private readonly ApiReferences $references) {}

    public function store(Request $request): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', ...self::FIELDS]);
        $reference = $input->reference('external_reference');
        $input->line('legal_name');
        $values = $this->values($input);
        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::COMPANY,
            $reference,
            $token,
            function (string $publicId): JsonResponse {
                $company = Company::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                // Withdrawn from sharing by the owner since: it no longer exists here.
                return $company->isSharedByApi() ? $this->respond(ApiPayload::receipt($company), 200) : ApiResponse::notFound();
            },
            // Shared from the start: its own program could not read it otherwise.
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::receipt(
                $this->records->create($token, $publicId, new Company([...$values, 'api_sharing' => ApiSharing::Always])),
            ), 201),
        );
    }

    public function update(Request $request, string $company): JsonResponse
    {
        $input = ApiInput::read($request, ['revision', ...self::FIELDS]);
        $seen = $input->revision('revision');
        $input->requireOneOf(self::FIELDS);
        $values = $this->values($input);
        $found = $this->sharedCompany($company);

        return $found === null
            ? ApiResponse::notFound()
            : $this->respond(ApiPayload::receipt($this->records->change($this->token($request), $found, $seen, $values)), 200);
    }

    /**
     * The fields present in the request, checked like the form of the panel.
     *
     * @return array<string, mixed>
     */
    private function values(ApiInput $input): array
    {
        return $input->present([
            'legal_name' => fn (): string => $input->line('legal_name'),
            'legal_form' => fn (): ?string => $input->optionalChoice('legal_form', array_column(LegalForm::cases(), 'value')),
            'address' => fn (): ?string => $input->optionalText('address', 500),
            'nif' => fn (): ?string => $input->optionalPattern('nif', '/\A\d{15,20}\z/', '15 to 20 digits'),
            'rc' => fn (): ?string => $input->optionalLine('rc', 50),
            'nis' => fn (): ?string => $input->optionalLine('nis', 50),
            'locale' => fn (): ?string => $input->optionalChoice('locale', Locales::codes()),
        ]);
    }
}
