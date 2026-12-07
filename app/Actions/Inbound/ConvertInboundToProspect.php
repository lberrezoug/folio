<?php

namespace App\Actions\Inbound;

use App\Enums\CompanySource;
use App\Enums\InboundSource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\User;

/** New prospect (company + contact) from a request whose sender is unknown. */
final class ConvertInboundToProspect
{
    use HandlesInboundRequest;

    /**
     * @param  array{legal_name: string, first_name?: string|null, last_name: string}  $data
     */
    public function handle(InboundRequest $request, array $data, User $user): Contact
    {
        return $this->onPending($request, function (InboundRequest $locked) use ($data, $user): Contact {
            $company = Company::query()->create([
                'legal_name' => $data['legal_name'],
                'source' => $locked->source === InboundSource::Form ? CompanySource::Website : CompanySource::Other,
            ]);

            $contact = Contact::query()->create([
                'company_id' => $company->id,
                'first_name' => $data['first_name'] ?? null,
                'last_name' => $data['last_name'],
                'email' => $locked->from_email,
                'phone' => $locked->phone,
            ]);

            $this->complete($locked, $contact, $user);

            return $contact;
        });
    }
}
