<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\LayoutDocumentType;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasDocumentLayout;
use App\Models\Concerns\HasDocumentLocale;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Models\Concerns\MarksCompanyAsClient;
use App\Models\Concerns\ReportsApiRemoval;
use App\Settings\DocumentSettings;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\SalesDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Quote or proforma. The number, issue date and validity end are
 * set at issue time (IssueSalesDocument). An accepted, refused or
 * expired document is locked; a numbered document is not deleted.
 *
 * Status, number and dates are not fillable: only the sales
 * actions modify them.
 *
 * @property int $id
 * @property SalesDocumentType $type
 * @property string|null $number
 * @property SalesDocumentStatus $status
 * @property int $company_id
 * @property int|null $contact_id
 * @property int|null $opportunity_id
 * @property int|null $source_quote_id
 * @property string $subject
 * @property string|null $payment_terms
 * @property int $validity_days
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $valid_until
 * @property BigDecimal $total
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property string|null $signed_file_path
 * @property int|null $terms_template_version_id
 * @property string|null $terms_file_path copy of the owner's own terms attached when first sent
 * @property string $public_id
 * @property string|null $api_token_name token that created the draft through the API
 * @property-read TemplateVersion|null $termsVersion
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read Opportunity|null $opportunity
 * @property-read SalesDocument|null $sourceQuote
 * @property-read ApiReference|null $apiReference
 * @property-read PreparedMission|null $preparedMission
 * @property-read Collection<int, Mission> $missions
 * @property-read Collection<int, SalesDocumentLine> $lines
 */
#[Fillable([
    'type', 'company_id', 'contact_id', 'opportunity_id', 'subject', 'payment_terms', 'validity_days',
])]
class SalesDocument extends Model
{
    /** @use HasFactory<SalesDocumentFactory> */
    use HasApiReference, HasDocumentLayout, HasDocumentLocale, HasFactory, HasPublicId, LogsModelActivity, MarksCompanyAsClient, ReportsApiRemoval;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
        'document_layout_id' => null,
        'status' => 'draft',
        'total' => '0.00',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            $original = SalesDocumentStatus::from((string) $document->getRawOriginal('status'));

            // Only exception: an expired quote can still be accepted (late signature).
            $lateSignature = $original === SalesDocumentStatus::Expired
                && $document->status === SalesDocumentStatus::Accepted;

            if ($original->isLocked() && ! $lateSignature && ! $document->changesLayoutOnly()) {
                throw LockedDocumentException::locked($document->label());
            }
        });

        static::deleting(function (self $document): void {
            if ($document->number !== null) {
                throw LockedDocumentException::numbered($document->label());
            }

            if ($document->hasProposals()) {
                throw LockedDocumentException::inUse($document->label(), 'une proposition commerciale');
            }
        });
    }

    /**
     * Default payment terms, taken from the sales kit.
     */
    public static function defaultPaymentTerms(DocumentSettings $settings): string
    {
        return implode("\n", [
            "Acompte de {$settings->deposit_percent} % à la commande, solde à la réception",
            "Paiement à {$settings->payment_term_days} jours",
            'Le présent devis est soumis aux conditions générales de prestation jointes',
        ]);
    }

    /**
     * "Le devis DEV-2026-001" or "Le devis brouillon", for messages.
     */
    /**
     * Has a sales proposal been generated from this document?
     */
    public function hasProposals(): bool
    {
        return Document::query()->where('sales_document_id', $this->id)->exists();
    }

    public function label(): string
    {
        $type = $this->type === SalesDocumentType::Quote ? 'Le devis' : 'La proforma';

        return $type.' '.($this->number ?? 'brouillon');
    }

    public function layoutType(): LayoutDocumentType
    {
        return $this->type === SalesDocumentType::Quote ? LayoutDocumentType::Quote : LayoutDocumentType::Proforma;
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
        return $this->status->isLocked();
    }

    /**
     * Recalculates the total from the saved lines.
     */
    public function refreshTotal(): void
    {
        $total = $this->lines()->get()->reduce(
            fn (BigDecimal $sum, SalesDocumentLine $line): BigDecimal => $sum->plus($line->total),
            BigDecimal::zero(),
        );

        $this->total = $total;
        $this->save();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfType(Builder $query, SalesDocumentType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    /**
     * Sent documents whose validity has passed.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOverdue(Builder $query, ?CarbonImmutable $today = null): Builder
    {
        return $query
            ->where('status', SalesDocumentStatus::Sent->value)
            ->whereDate('valid_until', '<', ($today ?? CarbonImmutable::today())->toDateString());
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['number', 'status', 'total', 'issued_on', 'valid_until', 'sent_at', 'accepted_at', 'source_quote_id', 'terms_template_version_id', 'terms_file_path', 'document_layout_id', 'api_token_name'];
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
     * Version of the general terms (CGP) attached when sending, kept for resends.
     *
     * @return BelongsTo<TemplateVersion, $this>
     */
    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'terms_template_version_id');
    }

    /**
     * @return BelongsTo<SalesDocument, $this>
     */
    public function sourceQuote(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_quote_id');
    }

    /**
     * @return HasMany<SalesDocument, $this>
     */
    public function proformas(): HasMany
    {
        return $this->hasMany(self::class, 'source_quote_id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'sales_document_id')->orderByDesc('id');
    }

    /**
     * @return HasMany<Mission, $this>
     */
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class, 'sales_document_id')->orderByDesc('id');
    }

    /**
     * @return HasMany<SalesDocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesDocumentLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Mission described through the API, created when this quote is accepted.
     *
     * @return HasOne<PreparedMission, $this>
     */
    public function preparedMission(): HasOne
    {
        return $this->hasOne(PreparedMission::class);
    }

    public function apiType(): string
    {
        return 'quote';
    }

    /**
     * Quotes only: proformas are not part of the API.
     */
    protected function isListedByApi(): bool
    {
        return $this->type === SalesDocumentType::Quote;
    }

    public function makesClient(): bool
    {
        return $this->status === SalesDocumentStatus::Accepted;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SalesDocumentType::class,
            'status' => SalesDocumentStatus::class,
            'validity_days' => 'integer',
            'issued_on' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'total' => AsBigDecimal::class,
            'sent_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
        ];
    }
}
