<?php

namespace App\Models;

use App\Enums\InteractionType;
use App\Models\Concerns\LogsModelActivity;
use App\Support\Crm\MeetingMinutesData;
use Carbon\CarbonImmutable;
use Database\Factories\InteractionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Interaction with a contact (call, meeting...). The summary is encrypted. The company
 * is not entered: it is copied from the contact on save.
 *
 * @property int $id
 * @property int $company_id
 * @property int $contact_id
 * @property CarbonImmutable $occurred_at
 * @property InteractionType $type
 * @property string $summary
 * @property array<string, mixed>|null $minutes structured minutes of a meeting (encrypted)
 * @property-read Contact $contact
 * @property-read Company $company
 */
#[Fillable(['contact_id', 'occurred_at', 'type', 'summary', 'minutes'])]
class Interaction extends Model
{
    /** @use HasFactory<InteractionFactory> */
    use HasFactory, LogsModelActivity;

    /** @var list<string> */
    protected array $sensitiveAttributes = ['summary', 'minutes'];

    protected static function booted(): void
    {
        static::saving(function (self $interaction): void {
            $interaction->minutes = MeetingMinutesData::normalize($interaction->minutes);

            if ($interaction->minutes !== null) {
                // Minutes only go with a meeting or a visit.
                if (! in_array($interaction->type, [InteractionType::Meeting, InteractionType::Visit], true)) {
                    throw ValidationException::withMessages(['minutes' => __('interactions.minutes.only_meeting')]);
                }

                MeetingMinutesData::validate($interaction->minutes);
            }

            if ($interaction->isDirty('contact_id') || ! $interaction->company_id) {
                $interaction->company_id = Contact::withTrashed()->findOrFail($interaction->contact_id)->company_id;
            }
        });
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'type' => InteractionType::class,
            'summary' => 'encrypted',
            'minutes' => 'encrypted:array',
        ];
    }
}
