<?php

namespace App\Actions\Inbound;

use App\Exceptions\InboundException;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\User;
use App\Support\Crm\EmailIndex;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The sender is an existing contact writing from another address: that
 * address is kept as a secondary e-mail, so the next requests attach at once.
 */
final class AttachInboundToContact
{
    use HandlesInboundRequest;

    public function handle(InboundRequest $request, Contact $contact, User $user): Contact
    {
        if ($contact->isAnonymized()) {
            throw InboundException::contactAnonymized();
        }

        return $this->onPending($request, function (InboundRequest $locked) use ($contact, $user): Contact {
            $owner = Contact::findByEmail($locked->from_email);

            if ($owner !== null && $owner->id !== $contact->id) {
                throw InboundException::emailTaken();
            }

            if ($owner === null && EmailIndex::hashOrNull($contact->email) !== EmailIndex::hash($locked->from_email)) {
                try {
                    $contact->secondaryEmails()->create(['email' => $locked->from_email]);
                } catch (UniqueConstraintViolationException) {
                    throw InboundException::emailTaken();
                }
            }

            $this->complete($locked, $contact, $user);

            return $contact;
        });
    }
}
