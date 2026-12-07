<?php

namespace App\Models;

use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Models\Concerns\LogsModelActivity;
use Carbon\CarbonImmutable;
use Database\Factories\DunningDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reminder draft for an overdue invoice. The recipient's e-mail is encrypted;
 * neither it nor the body appears in the activity log.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $step_days
 * @property DunningChannel $channel
 * @property string $template_key
 * @property string|null $recipient
 * @property string $subject
 * @property string $body
 * @property DunningDraftStatus $status
 * @property CarbonImmutable $generated_on
 * @property CarbonImmutable|null $sent_at
 * @property-read Invoice $invoice
 */
#[Fillable([
    'invoice_id', 'step_days', 'channel', 'template_key', 'recipient',
    'subject', 'body', 'generated_on',
])]
class DunningDraft extends Model
{
    /** @use HasFactory<DunningDraftFactory> */
    use HasFactory, LogsModelActivity;

    /** @var list<string> */
    protected array $sensitiveAttributes = ['recipient', 'body'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    public function isPending(): bool
    {
        return $this->status === DunningDraftStatus::Draft;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', DunningDraftStatus::Draft->value);
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['invoice_id', 'step_days', 'channel', 'status', 'sent_at'];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => DunningChannel::class,
            'status' => DunningDraftStatus::class,
            'recipient' => 'encrypted',
            'generated_on' => 'immutable_date',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
