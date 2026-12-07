<?php

namespace App\Actions\Dunning;

use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Enums\InteractionType;
use App\Exceptions\DunningException;
use App\Mail\DunningMail;
use App\Models\DunningDraft;
use App\Models\Interaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

/**
 * Sending a reminder by e-mail after owner validation (text reviewed and
 * editable), then a note in the contact's interactions. The e-mail is only
 * queued once the transaction is committed (DunningMail::afterCommit).
 */
final class SendDunning
{
    public function handle(DunningDraft $draft, string $to, string $subject, string $body): void
    {
        if ($draft->channel !== DunningChannel::Email) {
            throw DunningException::notAnEmail();
        }

        if (blank($to)) {
            throw DunningException::noRecipient();
        }

        // The form already validates the address; the action re-checks it for any other caller.
        if (Validator::make(['to' => $to], ['to' => ['email:rfc']])->fails()) {
            throw DunningException::invalidRecipient();
        }

        // A subject is never multiline: no header injection.
        $subject = trim((string) preg_replace('/\s+/', ' ', $subject));

        DB::transaction(function () use ($draft, $to, $subject, $body): void {
            $locked = DunningDraft::query()->lockForUpdate()->with('invoice')->findOrFail($draft->id);

            if (! $locked->isPending()) {
                throw DunningException::alreadyHandled();
            }

            if (! $locked->invoice->remaining()->isPositive()) {
                throw DunningException::invoiceSettled();
            }

            Mail::to($to)->queue(new DunningMail($subject, $body, $locked->id, $locked->invoice->documentLocale()));

            if ($locked->invoice->contact_id !== null) {
                Interaction::query()->create([
                    'contact_id' => $locked->invoice->contact_id,
                    'occurred_at' => CarbonImmutable::now(),
                    'type' => InteractionType::Email,
                    'summary' => "Relance envoyée : {$subject}",
                ]);
            }

            // The draft keeps the text actually sent (proof in case of dispute), not the generated one.
            $locked->forceFill([
                'recipient' => $to,
                'subject' => $subject,
                'body' => $body,
                'status' => DunningDraftStatus::Sent,
                'sent_at' => CarbonImmutable::now(),
            ])->save();
        });
    }
}
