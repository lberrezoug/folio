<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\LayoutDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasDocumentLayout;
use App\Models\Concerns\HasDocumentLocale;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Models\Concerns\MarksCompanyAsClient;
use App\Models\Concerns\ReportsApiRemoval;
use App\Support\InvoiceStatusResolver;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Deposit, balance, time-and-materials or plain invoice. The number, issue date
 * and due date are set at issue time (IssueInvoice). An issued invoice is
 * frozen: only its status, its payment and credit note totals and the choice
 * of its layout still change. It is never deleted; an error is corrected by a credit note.
 *
 * @property int $id
 * @property InvoiceType $type
 * @property string|null $number
 * @property InvoiceStatus $status
 * @property int $company_id
 * @property int|null $contact_id
 * @property int|null $opportunity_id
 * @property int|null $quote_id
 * @property int|null $mission_id
 * @property int|null $time_sheet_id
 * @property string $subject
 * @property string|null $payment_terms
 * @property int $payment_term_days
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $due_on
 * @property BigDecimal $total
 * @property BigDecimal $paid_total
 * @property BigDecimal $credited_total
 * @property array<string, string|null>|null $client_snapshot
 * @property string $public_id
 * @property string|null $api_token_name token that created the draft through the API
 * @property-read ApiReference|null $apiReference
 * @property-read Mission|null $mission
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read Opportunity|null $opportunity
 * @property-read SalesDocument|null $quote
 * @property-read Collection<int, InvoiceLine> $lines
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, CreditNote> $creditNotes
 */
#[Fillable([
    'type', 'company_id', 'contact_id', 'opportunity_id', 'quote_id', 'mission_id', 'time_sheet_id', 'subject',
    'payment_terms', 'payment_term_days',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasApiReference, HasDocumentLayout, HasDocumentLocale, HasFactory, HasPublicId, LogsModelActivity, MarksCompanyAsClient, ReportsApiRemoval;

    /**
     * Only attributes that still change after issuing.
     */
    private const BALANCE_ATTRIBUTES = ['status', 'paid_total', 'credited_total', 'updated_at'];

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
        'document_layout_id' => null,
        'status' => 'draft',
        'total' => '0.00',
        'paid_total' => '0.00',
        'credited_total' => '0.00',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            if ($invoice->getRawOriginal('status') === InvoiceStatus::Draft->value || $invoice->changesLayoutOnly()) {
                return;
            }

            $frozen = array_diff(array_keys($invoice->getDirty()), self::BALANCE_ATTRIBUTES);

            if ($frozen !== [] || $invoice->status === InvoiceStatus::Draft) {
                throw LockedDocumentException::locked($invoice->label(), feminine: true);
            }
        });

        static::deleting(function (self $invoice): void {
            if ($invoice->getRawOriginal('status') !== InvoiceStatus::Draft->value || $invoice->number !== null) {
                throw LockedDocumentException::numbered($invoice->label(), feminine: true);
            }
        });
    }

    /**
     * "La facture FAC-2026-001" or "La facture brouillon", for messages.
     */
    public function label(): string
    {
        return 'La facture '.($this->number ?? 'brouillon');
    }

    public function layoutType(): LayoutDocumentType
    {
        return LayoutDocumentType::Invoice;
    }

    /**
     * Is a line still waiting for its price? A price of 0 is a price.
     */
    public function hasMissingPrice(): bool
    {
        return $this->lines()->whereNull('unit_price')->exists();
    }

    public function isLocked(): bool
    {
        return $this->status !== InvoiceStatus::Draft;
    }

    /**
     * Remaining amount due: total - non-cancelled payments - credit notes.
     */
    public function remaining(): BigDecimal
    {
        return $this->total->minus($this->paid_total)->minus($this->credited_total);
    }

    /**
     * Recalculates the total from the saved lines (draft only).
     */
    public function refreshTotal(): void
    {
        $this->total = $this->lines()->get()->reduce(
            fn (BigDecimal $sum, InvoiceLine $line): BigDecimal => $sum->plus($line->total),
            BigDecimal::zero(),
        );
        $this->save();
    }

    /**
     * Recalculates the payment and credit note totals, then the status. To be called
     * within the transaction that locked the invoice.
     */
    public function refreshBalance(?CarbonImmutable $today = null): void
    {
        $this->paid_total = $this->payments()->whereNull('cancelled_at')->get()->reduce(
            fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($payment->amount),
            BigDecimal::zero(),
        );
        $this->credited_total = $this->creditNotes()->get()->reduce(
            fn (BigDecimal $sum, CreditNote $creditNote): BigDecimal => $sum->plus($creditNote->amount),
            BigDecimal::zero(),
        );
        $this->status = InvoiceStatusResolver::resolve(
            $this->total,
            $this->paid_total,
            $this->credited_total,
            $this->due_on ?? CarbonImmutable::today(),
            $today ?? CarbonImmutable::today(),
        );
        $this->save();
    }

    /**
     * Issued, unpaid invoices whose due date has passed but are not yet "en retard".
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBecomingOverdue(Builder $query, ?CarbonImmutable $today = null): Builder
    {
        return $query
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::PartiallyPaid->value])
            ->whereDate('due_on', '<', ($today ?? CarbonImmutable::today())->toDateString());
    }

    /**
     * Issued invoices, due before `$today` and not fully paid, whatever
     * the recorded status. Credit notes are taken into account by the query and by remaining().
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOverdueOn(Builder $query, CarbonImmutable $today): Builder
    {
        return $query
            ->whereIn('status', [
                InvoiceStatus::Issued->value,
                InvoiceStatus::PartiallyPaid->value,
                InvoiceStatus::Overdue->value,
            ])
            ->whereDate('due_on', '<', $today->toDateString())
            // Positive remaining amount: total - payments - credit notes (same rule as remaining()).
            ->whereRaw('total - paid_total - credited_total > 0');
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['number', 'status', 'total', 'paid_total', 'credited_total', 'issued_on', 'due_on', 'document_layout_id', 'api_token_name'];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Opportunity, $this>
     */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class)->withTrashed();
    }

    /**
     * @return BelongsTo<SalesDocument, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'quote_id');
    }

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return BelongsTo<TimeSheet, $this>
     */
    public function timeSheet(): BelongsTo
    {
        return $this->belongsTo(TimeSheet::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }

    public function makesClient(): bool
    {
        return $this->number !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'payment_term_days' => 'integer',
            'issued_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'total' => AsBigDecimal::class,
            'paid_total' => AsBigDecimal::class,
            'credited_total' => AsBigDecimal::class,
            'client_snapshot' => 'encrypted:array',
        ];
    }

    /**
     * Customer details to freeze on the record: the issued invoice (and its credit notes)
     * then display them as at issue time, even if the contact is anonymized.
     *
     * @return array<string, string|null>
     */
    public static function clientSnapshotFor(Company $company, ?Contact $contact): array
    {
        return [
            'legal_name' => $company->legal_name,
            'address' => $company->address,
            'nif' => $company->nif,
            'rc' => $company->rc,
            'nis' => $company->nis,
            'contact_name' => $contact?->full_name,
            'contact_job_title' => $contact?->job_title,
        ];
    }

    /**
     * Snapshot of the issued invoice, or current details for a draft
     * (and for an invoice issued before the snapshot existed, as long as
     * the command folio:snapshot-issued-invoices has not been run).
     *
     * @return array<string, string|null>
     */
    public function clientDetails(): array
    {
        return $this->client_snapshot ?? self::clientSnapshotFor($this->company, $this->contact);
    }
}
