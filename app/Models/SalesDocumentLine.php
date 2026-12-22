<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\ServiceUnit;
use App\Exceptions\LockedDocumentException;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Database\Factories\SalesDocumentLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Line of a quote or proforma. The total is always recalculated here
 * (quantity x unit price, rounded to the cent), never taken from input; the document
 * total follows each line save or deletion.
 *
 * No log of its own: the change in the total is traced on the document.
 *
 * @property int $id
 * @property int $sales_document_id
 * @property int $position
 * @property int|null $service_id
 * @property string $description
 * @property BigDecimal $quantity
 * @property ServiceUnit $unit
 * @property BigDecimal|null $unit_price null while a draft waits for its price: the quote cannot be issued
 * @property BigDecimal $total
 * @property-read SalesDocument $document
 */
#[Fillable(['position', 'service_id', 'description', 'quantity', 'unit', 'unit_price'])]
class SalesDocumentLine extends Model
{
    /** @use HasFactory<SalesDocumentLineFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            if (! $line->position) {
                $line->position = (int) static::query()
                    ->where('sales_document_id', $line->sales_document_id)
                    ->max('position') + 1;
            }
        });

        static::saving(function (self $line): void {
            $line->ensureDocumentIsEditable();

            $line->total = $line->unit_price === null ? BigDecimal::zero() : static::computeTotal($line->quantity, $line->unit_price);
        });

        static::deleting(fn (self $line) => $line->ensureDocumentIsEditable());

        static::saved(fn (self $line) => $line->document->refreshTotal());
        static::deleted(fn (self $line) => $line->document->refreshTotal());
    }

    /**
     * Quantity x unit price rounded to the cent; also used for the form preview.
     */
    public static function computeTotal(BigNumber|string $quantity, BigNumber|string $unitPrice): BigDecimal
    {
        return BigDecimal::of($quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HalfUp);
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

    private function ensureDocumentIsEditable(): void
    {
        // Lines read together (form of a quote) come without it.
        $this->loadMissing('document');

        if ($this->document->isLocked()) {
            throw LockedDocumentException::locked($this->document->label());
        }
    }

    /**
     * @return BelongsTo<SalesDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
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
