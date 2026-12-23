<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\LayoutDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasDocumentLayout;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\CreditNoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Credit note on an issued invoice, numbered (AV-) from creation by IssueCreditNote.
 * Accounting record: neither editable (except the choice of its layout) nor deletable. The amount is positive in the
 * database and displayed as negative on the PDF.
 *
 * @property int $id
 * @property string $number
 * @property int $invoice_id
 * @property CarbonImmutable $issued_on
 * @property string $reason
 * @property BigDecimal $amount
 * @property string $public_id
 * @property-read Invoice $invoice
 */
class CreditNote extends Model
{
    /** @use HasFactory<CreditNoteFactory> */
    use HasDocumentLayout, HasFactory, HasPublicId, LogsModelActivity;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'document_layout_id' => null,
    ];

    protected static function booted(): void
    {
        static::updating(function (self $creditNote): void {
            if (! $creditNote->changesLayoutOnly()) {
                throw LockedDocumentException::accountingRecord($creditNote->label());
            }
        });
        static::deleting(fn (self $creditNote) => throw LockedDocumentException::accountingRecord($creditNote->label()));
    }

    public function label(): string
    {
        return "L'avoir {$this->number}";
    }

    /**
     * Credit note equal to the invoice total: "totally cancelling".
     */
    public function isTotal(): bool
    {
        return $this->amount->isEqualTo($this->invoice->total);
    }

    public function layoutType(): LayoutDocumentType
    {
        return LayoutDocumentType::CreditNote;
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['number', 'invoice_id', 'issued_on', 'reason', 'amount', 'document_layout_id'];
    }

    /**
     * A credit note is written in the language of the invoice it corrects.
     */
    public function documentLocale(): string
    {
        return $this->invoice->documentLocale();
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
            'issued_on' => 'immutable_date',
            'amount' => AsBigDecimal::class,
        ];
    }
}
