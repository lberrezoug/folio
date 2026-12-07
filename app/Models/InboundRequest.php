<?php

namespace App\Models;

use App\Enums\InboundRequestStatus;
use App\Enums\InboundSource;
use App\Support\Crm\EmailIndex;
use Carbon\CarbonImmutable;
use Database\Factories\InboundRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Request read from the inbound mailbox (website form or direct e-mail).
 * Sender, phone, subject, deadline and text are encrypted (law 18-07);
 * processed, ignored, spam and automatic requests are deleted after 30 days,
 * requests never handled after 90 days. A matching contact is only proposed:
 * the declared address (form field, Reply-To) proves nothing.
 *
 * @property int $id
 * @property string $message_hash
 * @property InboundSource $source
 * @property string|null $source_name
 * @property InboundRequestStatus $status
 * @property CarbonImmutable $received_at
 * @property string|null $from_name
 * @property string $from_email
 * @property string $from_email_hash
 * @property string|null $phone
 * @property string|null $company_name
 * @property string|null $subject
 * @property string|null $deadline
 * @property string $body
 * @property int|null $suggested_contact_id
 * @property int|null $contact_id
 * @property int|null $company_id
 * @property int|null $opportunity_id
 * @property int|null $processed_by
 * @property CarbonImmutable|null $processed_at
 * @property-read Contact|null $suggestedContact
 * @property-read Contact|null $contact
 * @property-read Company|null $company
 * @property-read Opportunity|null $opportunity
 */
#[Fillable(['message_hash', 'source', 'source_name', 'status', 'received_at', 'from_name', 'from_email', 'phone', 'company_name', 'subject', 'deadline', 'body', 'suggested_contact_id'])]
class InboundRequest extends Model
{
    /** @use HasFactory<InboundRequestFactory> */
    use HasFactory;

    public const RETENTION_DAYS = 30;

    public const PENDING_RETENTION_DAYS = 90;

    protected static function booted(): void
    {
        static::saving(function (self $request): void {
            $request->from_email_hash = EmailIndex::hash($request->from_email);
        });
    }

    public function isPending(): bool
    {
        return $this->status === InboundRequestStatus::New;
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function suggestedContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'suggested_contact_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Opportunity, $this>
     */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => InboundSource::class,
            'status' => InboundRequestStatus::class,
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'from_name' => 'encrypted',
            'from_email' => 'encrypted',
            'phone' => 'encrypted',
            'company_name' => 'encrypted',
            'subject' => 'encrypted',
            'deadline' => 'encrypted',
            'body' => 'encrypted',
        ];
    }
}
