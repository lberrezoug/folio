<?php

namespace App\Mail;

use App\Enums\DunningDraftStatus;
use App\Models\DunningDraft;
use Throwable;

/**
 * Invoice dunning e-mail: same template and same encrypted job as
 * MissionUpdateMail. If sending fails permanently in the queue, the draft
 * goes back to "to validate" so the owner can resend it.
 */
class DunningMail extends MissionUpdateMail
{
    // Ordinary property with a default value: a message queued before the
    // deployment (without this property) must be able to be deserialized and then fail cleanly.
    public ?int $draftId = null;

    public function __construct(string $subject, string $body, ?int $draftId = null, ?string $locale = null)
    {
        parent::__construct($subject, $body, $locale);
        $this->draftId = $draftId;
    }

    public function failed(Throwable $exception): void
    {
        if ($this->draftId === null) {
            return;
        }

        // Draft by draft (not in bulk) so the activity log records the Sent -> Draft return.
        DunningDraft::query()
            ->whereKey($this->draftId)
            ->where('status', DunningDraftStatus::Sent->value)
            ->get()
            ->each(fn (DunningDraft $draft) => $draft->forceFill(['status' => DunningDraftStatus::Draft, 'sent_at' => null])->save());
    }
}
