<?php

namespace App\Models;

use App\Enums\ApiSharing;
use App\Enums\CompanySource;
use App\Enums\LegalForm;
use App\Enums\SalesDocumentType;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Settings\ApiSettings;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Customer company or prospect: the customer record of the sales kit.
 * NIF and notes are encrypted in the database (`encrypted` cast).
 *
 * @property int $id
 * @property string $legal_name
 * @property string|null $locale language of documents and e-mails; null = documents default
 * @property LegalForm|null $legal_form
 * @property string|null $nif
 * @property CompanySource|null $source
 * @property bool $purchase_order_required
 * @property bool $proforma_required
 * @property int|null $observed_payment_days
 * @property string $public_id
 * @property ApiSharing $api_sharing
 * @property CarbonImmutable|null $client_since
 * @property CarbonImmutable|null $api_shared_at
 * @property string|null $address
 * @property string|null $rc
 * @property string|null $nis
 * @property string|null $api_token_name token that created the company through the API
 * @property CarbonImmutable|null $updated_at
 * @property-read ApiReference|null $apiReference
 */
#[Fillable([
    'legal_name', 'legal_form', 'address', 'nif', 'rc', 'nis',
    'purchase_order_required', 'proforma_required', 'purchasing_process',
    'usual_payment_method', 'observed_payment_days', 'source', 'notes',
    'locale', 'api_sharing',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasApiReference, HasFactory, HasPublicId, LogsModelActivity, SoftDeletes;

    protected $attributes = [
        'api_sharing' => 'auto',
        'api_token_name' => null,
        'client_since' => null,
        'api_shared_at' => null,
        'deleted_at' => null,
    ];

    protected static function booted(): void
    {
        // A company that starts being shared brings all its records with it: api_shared_at.
        static::saving(function (self $company): void {
            if ($company->isSharedByApi() && ! $company->wasSharedByApi()) {
                $company->api_shared_at = CarbonImmutable::now();
            }
        });

        static::saved(function (self $company): void {
            if ($company->isSharedByApi()) {
                if ($company->wasRecentlyCreated || $company->wasChanged(['api_sharing', 'client_since', 'deleted_at'])) {
                    ApiRemoval::forget('company', $company->public_id);
                    $company->forgetRemovalsOfRecords();
                }
            } elseif ($company->wasChanged('api_sharing') && $company->api_shared_at !== null && ! $company->trashed()) {
                ApiRemoval::record('company', $company->public_id, ApiRemoval::WITHDRAWN);
            }
        });

        static::deleted(function (self $company): void {
            if ($company->api_shared_at !== null) {
                ApiRemoval::record('company', $company->public_id, ApiRemoval::DELETED);
            }
        });
    }

    /**
     * Companies the API returns.
     *
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopeSharedByApi(Builder $query): Builder
    {
        return $query->where(fn (Builder $sharing) => $sharing
            ->where('api_sharing', ApiSharing::Always->value)
            ->orWhere(fn (Builder $auto) => $auto->where('api_sharing', ApiSharing::Auto->value)
                ->unless(app(ApiSettings::class)->share_all, fn (Builder $clients) => $clients->whereNotNull('client_since'))));
    }

    public function isSharedByApi(): bool
    {
        return ! $this->trashed() && self::sharedWith($this->api_sharing, $this->client_since);
    }

    public function apiType(): string
    {
        return 'company';
    }

    public function markAsClient(): void
    {
        // Bookkeeping of the API, not a change someone made: nothing for the activity log.
        $this->disableLogging();
        $this->client_since = CarbonImmutable::now();
        $this->save();
        $this->enableLogging();
    }

    /**
     * Records listed again must not stay in the deletions (moved here, or restored while the
     * company was not shared). Soft-deleted contacts keep theirs.
     */
    public function forgetRemovalsOfRecords(): void
    {
        foreach (['contact' => $this->contacts(), 'contract' => $this->contracts(), 'mission' => $this->missions(), 'quote' => $this->quotes(), 'invoice' => $this->invoices()] as $type => $records) {
            ApiRemoval::query()->where('type', $type)
                ->whereIn('public_id', $records->reorder()->select('public_id')->toBase())
                ->delete();
        }
    }

    private function wasSharedByApi(): bool
    {
        return $this->exists
            && $this->getRawOriginal('deleted_at') === null
            && self::sharedWith(ApiSharing::from($this->getRawOriginal('api_sharing') ?? 'auto'), $this->getRawOriginal('client_since'));
    }

    private static function sharedWith(ApiSharing $sharing, mixed $clientSince): bool
    {
        return $sharing === ApiSharing::Always || ($sharing === ApiSharing::Auto && ($clientSince !== null || app(ApiSettings::class)->share_all));
    }

    /** @var list<string> */
    protected array $sensitiveAttributes = ['nif', 'notes'];

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @return HasMany<Interaction, $this>
     */
    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<SalesDocument, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(SalesDocument::class)->where('type', SalesDocumentType::Quote->value)->orderByDesc('id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Mission, $this>
     */
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class)->orderByDesc('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legal_form' => LegalForm::class,
            'source' => CompanySource::class,
            'nif' => 'encrypted',
            'notes' => 'encrypted',
            'purchase_order_required' => 'boolean',
            'proforma_required' => 'boolean',
            'observed_payment_days' => 'integer',
            'api_sharing' => ApiSharing::class,
            'client_since' => 'immutable_datetime',
            'api_shared_at' => 'immutable_datetime',
        ];
    }
}
