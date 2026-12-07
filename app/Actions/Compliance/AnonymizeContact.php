<?php

namespace App\Actions\Compliance;

use App\Actions\Dunning\DismissDunning;
use App\Enums\DunningDraftStatus;
use App\Exceptions\ComplianceException;
use App\Models\Contact;
use App\Models\DunningDraft;
use App\Models\InboundRequest;
use App\Models\Interaction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Right to erasure (law 18-07): erases a contact's personal data
 * without touching accounting records, which are kept 10 years and never anonymized
 * (they show the customer snapshot frozen at issue time).
 *
 * Eloquent saves are silent: an "updated" event in the
 * log would otherwise copy back the old values being erased. Existing log
 * entries keep their event and date, without the values.
 */
final class AnonymizeContact
{
    /** Plain-text contact fields copied into the activity log. */
    private const LOGGED_PERSONAL_FIELDS = ['first_name', 'last_name', 'job_title'];

    public const SUMMARY_PLACEHOLDER = '[anonymisé]';

    public function __construct(private readonly DismissDunning $dismissDunning) {}

    public function handle(Contact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $locked = Contact::withTrashed()->lockForUpdate()->findOrFail($contact->id);

            if ($locked->isAnonymized()) {
                throw ComplianceException::alreadyAnonymized();
            }

            $this->ensureAccountingRecordsAreSnapshotted($locked);

            // Inbound requests of this person (linked, proposed, or from one of its addresses).
            $hashes = array_values(array_filter([$locked->email_hash, ...$locked->secondaryEmails()->pluck('email_hash')->all()]));
            InboundRequest::query()
                ->where(fn ($query) => $query->where('contact_id', $locked->id)->orWhere('suggested_contact_id', $locked->id)
                    ->when($hashes !== [], fn ($byAddress) => $byAddress->orWhereIn('from_email_hash', $hashes)))
                ->delete();

            $locked->forceFill([
                'first_name' => null,
                'last_name' => "Contact anonymisé n° {$locked->id}",
                'job_title' => null,
                'email' => null,
                'email_hash' => null,
                'phone' => null,
                'anonymized_at' => CarbonImmutable::now(),
                'retention_flagged_at' => null,
            ])->saveQuietly();

            $locked->secondaryEmails()->delete();

            $locked->interactions()->each(function (Interaction $interaction): void {
                $interaction->forceFill(['summary' => self::SUMMARY_PLACEHOLDER, 'minutes' => null])->saveQuietly();
            });

            $this->scrubActivityLog($locked);
            $this->dismissPendingDunning($locked);

            activity('compliance')
                ->performedOn($locked)
                ->event('anonymized')
                ->log('Anonymisation du contact');

            $contact->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }

    private function ensureAccountingRecordsAreSnapshotted(Contact $contact): void
    {
        /** @var list<string> $numbers */
        $numbers = Invoice::query()
            ->where('contact_id', $contact->id)
            ->whereNotNull('number')
            ->whereNull('client_snapshot')
            ->orderBy('id')
            ->pluck('number')
            ->all();

        if ($numbers !== []) {
            throw ComplianceException::missingSnapshot($numbers);
        }
    }

    private function scrubActivityLog(Contact $contact): void
    {
        Activity::query()
            ->where('subject_type', $contact->getMorphClass())
            ->where('subject_id', $contact->id)
            ->lockForUpdate()
            ->get()
            ->each(function (Activity $activity): void {
                $changes = $activity->attribute_changes?->all() ?? [];

                foreach (['attributes', 'old'] as $side) {
                    if (! isset($changes[$side]) || ! is_array($changes[$side])) {
                        continue;
                    }

                    foreach (self::LOGGED_PERSONAL_FIELDS as $field) {
                        if (array_key_exists($field, $changes[$side])) {
                            $changes[$side][$field] = null;
                        }
                    }
                }

                $activity->attribute_changes = collect($changes);
                $activity->save();
            });
    }

    /**
     * Pending drafts are discarded; all discarded drafts then
     * lose recipient and text (which quote the contact). Reminders
     * already sent stay as they are: a record of the correspondence.
     */
    private function dismissPendingDunning(Contact $contact): void
    {
        $ofContact = fn () => DunningDraft::query()
            ->whereHas('invoice', fn ($query) => $query->where('contact_id', $contact->id));

        $ofContact()->pending()->get()
            ->each(fn (DunningDraft $draft) => $this->dismissDunning->handle($draft));

        $ofContact()->where('status', DunningDraftStatus::Dismissed->value)->lockForUpdate()->get()
            ->each(function (DunningDraft $draft): void {
                $draft->forceFill(['recipient' => null, 'body' => self::SUMMARY_PLACEHOLDER])->saveQuietly();
            });
    }
}
