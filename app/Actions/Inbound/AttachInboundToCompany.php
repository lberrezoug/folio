<?php

namespace App\Actions\Inbound;

use App\Models\Company;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\User;

/** The sender becomes a new contact of an existing company. */
final class AttachInboundToCompany
{
    use HandlesInboundRequest;

    /**
     * @param  array{first_name?: string|null, last_name: string}  $data
     */
    public function handle(InboundRequest $request, Company $company, array $data, User $user): Contact
    {
        return $this->onPending($request, function (InboundRequest $locked) use ($company, $data, $user): Contact {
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
