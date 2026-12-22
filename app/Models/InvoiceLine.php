<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\ServiceUnit;
use App\Exceptions\LockedDocumentException;
use Brick\Math\BigDecimal;
use Database\Factories\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Invoice line. The total is always recalculated (quantity x unit price), never
 * taken from input. Only a deposit deduction line (deducted_invoice_id,
 * set by the balance action) carries a negative price.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $position
 * @property int|null $service_id
 * @property int|null $deducted_invoice_id
 * @property string $description
 * @property BigDecimal $quantity
 * @property ServiceUnit $unit
 * @property BigDecimal|null $unit_price null while a draft waits for its price: the invoice cannot be issued
 * @property BigDecimal $total
 * @property-read Invoice $invoice
 * @property-read Invoice|null $deductedInvoice
 */
#[Fillable(['position', 'service_id', 'description', 'quantity', 'unit', 'unit_price'])]
class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            if (! $line->position) {
                $line->position = (int) static::query()
                    ->where('invoice_id', $line->invoice_id)
                    ->max('position') + 1;
            }
        });

        static::saving(function (self $line): void {
            $line->ensureInvoiceIsEditable();

            if ($line->unit_price?->isNegative() && $line->deducted_invoice_id === null) {
                throw new InvalidArgumentException('Un prix unitaire négatif est réservé aux déductions d\'acompte.');
            }

            $line->total = $line->unit_price === null ? BigDecimal::zero() : SalesDocumentLine::computeTotal($line->quantity, $line->unit_price);
        });

        static::deleting(fn (self $line) => $line->ensureInvoiceIsEditable());

        static::saved(fn (self $line) => $line->invoice->refreshTotal());
        static::deleted(fn (self $line) => $line->invoice->refreshTotal());
    }

    public function isDeduction(): bool
    {
        return $this->deducted_invoice_id !== null;
    }

    /**
     * "1", "2,5": quantity without needless zeros, decimal comma.
     */
    public function displayQuantity(): string
    {
        $value = (string) $this->quantity;

        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return str_replace('.', ',', $value);
    }

    private function ensureInvoiceIsEditable(): void
    {
        // Lines read together (form of an invoice) come without it.
        $this->loadMissing('invoice');

        if ($this->invoice->isLocked()) {
            throw LockedDocumentException::locked($this->invoice->label(), feminine: true);
        }
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function deductedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'deducted_invoice_id');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity' => AsBigDecimal::class,
            'unit' => ServiceUnit::class,
            'unit_price' => AsBigDecimal::class,
            'total' => AsBigDecimal::class,
        ];
    }
}
