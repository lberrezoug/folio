<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Contact;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiRecords;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contacts (permission contacts:write). A contact stays in its company, and an anonymised
 * contact is never filled in again.
 */
class ContactController extends WriteController
{
    private const FIELDS = ['first_name', 'last_name', 'job_title', 'email', 'phone', 'is_signatory', 'is_billing_contact', 'locale'];

    public function __construct(private readonly ApiRecords $records, private readonly ApiReferences $references) {}

    public function store(Request $request, string $company): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', ...self::FIELDS]);
        $reference = $input->reference('external_reference');
        $input->line('last_name', 100);
        $values = $this->values($input);
        $found = $this->sharedCompany($company);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $token = $this->token($request);

        return $this->references->once(
            ApiReferences::CONTACT,
            $reference,
            $token,
            function (string $publicId) use ($found): JsonResponse {
                $contact = Contact::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $contact->company_id === $found->id ? $this->respond(ApiPayload::receipt($contact), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::receipt(
                $this->records->create($token, $publicId, new Contact([...$values, 'company_id' => $found->id])),
            ), 201),
        );
    }

    public function update(Request $request, string $contact): JsonResponse
    {
        $input = ApiInput::read($request, ['revision', ...self::FIELDS]);
        $seen = $input->revision('revision');
        $input->requireOneOf(self::FIELDS);
        $values = $this->values($input);
        $found = Contact::query()->where('public_id', $contact)->whereHas('company', $this->shared(...))->first();

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $changed = $this->records->change($this->token($request), $found, $seen, $values, function (Contact $current): void {
            if ($current->isAnonymized()) {
                ApiResponse::abort(409, 'invalid_state', 'This contact was anonymised.');
            }
        });

        return $this->respond(ApiPayload::receipt($changed), 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ApiInput $input): array
    {
        return $input->present([
            'first_name' => fn (): ?string => $input->optionalLine('first_name', 100),
            'last_name' => fn (): string => $input->line('last_name', 100),
            'job_title' => fn (): ?string => $input->optionalLine('job_title', 150),
            'email' => fn (): ?string => $input->optionalEmail('email'),
            'phone' => fn (): ?string => $input->optionalPattern('phone', '/\A[0-9+(). \/-]{3,30}\z/', 'a phone number of 3 to 30 characters'),
            'is_signatory' => fn (): bool => $input->boolean('is_signatory'),
            'is_billing_contact' => fn (): bool => $input->boolean('is_billing_contact'),
            'locale' => fn (): ?string => $input->optionalChoice('locale', Locales::codes()),
        ]);
    }
}
