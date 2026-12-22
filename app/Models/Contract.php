<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasDocumentLocale;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Models\Concerns\MarksCompanyAsClient;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contract, amendment or NDA written by the owner outside Folio: Folio keeps the attached
 * document (file_path), links it to the client, quote and missions, numbers it when it is
 * issued and keeps the signed version. The number, issue date and status are
 * set by the actions (IssueContract...). An issued contract is frozen: only its
 * status, its signed version and the cancellation reason still change. A signed
 * or cancelled contract no longer changes at all, and no numbered contract can be deleted.
 *
 * @property int $id
 * @property ContractType $type
 * @property ContractStatus $status
 * @property string|null $number
 * @property int|null $parent_id
 * @property int $company_id
 * @property int|null $contact_id
 * @property int|null $sales_document_id
 * @property string $title
 * @property string|null $file_path document attached by the owner (private disk)
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property BigDecimal|null $amount
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $signed_on
 * @property string|null $signed_file_path
 * @property string|null $cancellation_reason
 * @property-read Contract|null $parent
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read SalesDocument|null $quote
 * @property-read Collection<int, Contract> $addenda
 * @property string $public_id
 * @property string|null $api_token_name token that created the draft through the API
 * @property CarbonImmutable|null $updated_at
 * @property-read ApiReference|null $apiReference
 */
#[Fillable([
    'type', 'parent_id', 'company_id', 'contact_id', 'sales_document_id',
    'title', 'file_path', 'starts_on', 'ends_on', 'amount',
])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasApiReference, HasDocumentLocale, HasFactory, HasPublicId, LogsModelActivity, MarksCompanyAsClient;

    /**
     * Only attributes that still change after issuing.
     */
    private const STATE_ATTRIBUTES = ['status', 'signed_on', 'signed_file_path', 'cancellation_reason', 'updated_at'];

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
        'status' => 'draft',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $contract): void {
            $original = ContractStatus::from($contract->getRawOriginal('status'));

            if ($original === ContractStatus::Draft || $contract->getDirty() === []) {
                return;
            }

            $frozen = array_diff(array_keys($contract->getDirty()), self::STATE_ATTRIBUTES);

            if ($original !== ContractStatus::Issued || $frozen !== [] || $contract->status === ContractStatus::Draft) {
                throw LockedDocumentException::locked($contract->label());
            }
        });

        static::deleting(function (self $contract): void {
            if ($contract->getRawOriginal('status') !== ContractStatus::Draft->value || $contract->number !== null) {
                throw LockedDocumentException::numbered($contract->label());
            }
        });
    }

    /**
     * "Le contrat CTR-2026-001" or "Le contrat brouillon", for messages.
     */
    public function label(): string
    {
        return $this->type->withArticle().' '.($this->number ?? 'brouillon');
    }

    public function apiType(): string
    {
        return 'contract';
    }

    public function isLocked(): bool
    {
        return $this->status !== ContractStatus::Draft;
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['number', 'status', 'issued_on', 'signed_on'];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    /**
     * @return HasMany<Mission, $this>
     */
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class)->orderByDesc('id');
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
     * @return BelongsTo<SalesDocument, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    public function makesClient(): bool
    {
        // A non-disclosure agreement is signed before there is any business.
        return $this->status === ContractStatus::Signed && $this->type !== ContractType::Nda;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ContractType::class,
            'status' => ContractStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'issued_on' => 'immutable_date',
            'signed_on' => 'immutable_date',
            'amount' => AsBigDecimal::class,
        ];
    }
}
