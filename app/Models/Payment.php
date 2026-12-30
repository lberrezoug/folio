<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\PaymentMethod;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Payment received on an invoice (revenue at payment date). Accounting record: a
 * payment entered by mistake is not deleted, it is cancelled once with a
 * reason (CancelPayment) and then drops out of the totals.
 *
 * @property int $id
 * @property int $invoice_id
 * @property CarbonImmutable $paid_on
 * @property BigDecimal $amount
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $attachment_path
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string $public_id
 * @property string|null $api_token_name token that recorded the payment through the API
 * @property-read ApiReference|null $apiReference
 * @property-read Invoice $invoice
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasApiReference, HasFactory, HasPublicId, LogsModelActivity;

    private const CANCELLATION_ATTRIBUTES = ['cancelled_at', 'cancellation_reason', 'updated_at'];

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
    ];

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            $cancelling = $payment->getRawOriginal('cancelled_at') === null
                && $payment->cancelled_at !== null
                && array_diff(array_keys($payment->getDirty()), self::CANCELLATION_ATTRIBUTES) === [];

            if (! $cancelling) {
                throw LockedDocumentException::accountingRecord($payment->label());
            }
        });

        static::deleting(fn (self $payment) => throw LockedDocumentException::accountingRecord($payment->label()));
    }

    public function label(): string
    {
        return 'Le paiement du '.$this->paid_on->format('d/m/Y');
    }

    public function apiType(): string
    {
        return 'payment';
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Payments counted in revenue.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['invoice_id', 'paid_on', 'amount', 'method', 'reference', 'cancelled_at', 'cancellation_reason'];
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
            'paid_on' => 'immutable_date',
            'amount' => AsBigDecimal::class,
            'method' => PaymentMethod::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
