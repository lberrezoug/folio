<?php

namespace App\Actions\Inbound;

use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Support\Inbound\InboundMessage;
use App\Support\Inbound\InboundMessageParser;
use Illuminate\Support\Str;

/**
 * Stores one mailbox message as an inbound request (once: Message-ID + sender).
 * A contact whose main or secondary address matches is only proposed: the
 * declared address (form field, Reply-To) can be forged, so nothing is written
 * to a contact's history before the owner confirms.
 */
class ProcessInboundMessage
{
    public function __construct(private readonly InboundMessageParser $parser) {}

    public function handle(InboundMessage $message): InboundRequest
    {
        $fingerprint = $message->fingerprint();

        $existing = InboundRequest::query()->where('message_hash', $fingerprint)->first();
        if ($existing !== null) {
            return $existing;
        }

        $parsed = $this->parser->parse($message);
        $contact = $parsed->automatic ? null : Contact::findByEmail($parsed->email);

        return InboundRequest::query()->create([
            'message_hash' => $fingerprint,
            'source' => $parsed->source,
            'source_name' => $parsed->sourceName,
            'status' => $parsed->automatic ? InboundRequestStatus::Automatic : InboundRequestStatus::New,
            'received_at' => $message->receivedAt,
            'from_name' => $parsed->name,
            'from_email' => $parsed->email,
            'phone' => $parsed->phone,
            'company_name' => $parsed->company,
            'subject' => $parsed->subject,
            'deadline' => $parsed->deadline,
            'body' => $parsed->body,
            'suggested_contact_id' => $contact?->id,
        ]);
    }

    /** Text of the history entry created from a request. */
    public static function summary(InboundRequest $request): string
    {
        $head = $request->source === InboundSource::Form ? 'Formulaire du site' : 'E-mail reçu';
        $details = array_filter([
            $request->source === InboundSource::Email ? $request->subject : null,
            $request->deadline !== null ? "échéance : {$request->deadline}" : null,
        ]);

        return Str::limit(
            $head.($details !== [] ? ' ('.implode(', ', $details).')' : '')."\n\n".$request->body,
            5000,
        );
    }
}
