<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\MissionStatus;
use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Models\Concerns\MarksCompanyAsClient;
use App\Models\Concerns\ReportsApiRemoval;
use App\Support\Locales;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\MissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mission carried out for a customer, from a quote and/or a contract. Everything
 * in it stays editable; what comes out of it (invoices, signed acceptance reports, validated time sheets)
 * is frozen by its own rules.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $contact_id
 * @property int|null $sales_document_id
 * @property int|null $contract_id
 * @property string $title
 * @property MissionStatus $status
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $planned_end_on
 * @property CarbonImmutable|null $ended_on
 * @property BigDecimal|null $daily_rate
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read SalesDocument|null $quote
 * @property-read Contract|null $contract
 * @property-read ApiReference|null $apiReference
 * @property-read Collection<int, MissionChecklistItem> $checklistItems
 * @property-read Collection<int, MissionTask> $tasks
 * @property-read Collection<int, TimeEntry> $timeEntries
 * @property-read Collection<int, TimeSheet> $timeSheets
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Collection<int, AcceptanceReport> $acceptanceReports
 * @property-read Collection<int, InterventionReport> $interventionReports
 * @property string $public_id
 * @property string|null $api_token_name token that prepared the mission through the API
 */
#[Fillable([
    'company_id', 'contact_id', 'sales_document_id', 'contract_id', 'title', 'status',
    'starts_on', 'planned_end_on', 'ended_on', 'daily_rate',
])]
class Mission extends Model
{
    /** @use HasFactory<MissionFactory> */
    use HasApiReference, HasFactory, HasPublicId, LogsModelActivity, MarksCompanyAsClient, ReportsApiRemoval;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
        'status' => 'planned',
    ];

    protected static function booted(): void
    {
        // The API shows on a quote whether it has a mission: its clients look for changes by date.
        $touch = fn (self $mission) => $mission->sales_document_id === null ? null
            : SalesDocument::query()->whereKey($mission->sales_document_id)->update(['updated_at' => now()]);
        static::created($touch);
        static::deleted($touch);
    }

    /**
     * "La mission 'Audit reseau'", for messages.
     */
    public function label(): string
    {
        return "La mission « {$this->title} »";
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * Mission documents (acceptance report, intervention report, time sheet, updates)
     * follow the language of the client.
     */
    public function documentLocale(): string
    {
        return Locales::forClient($this->contact?->locale, $this->company->locale);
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

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return HasMany<MissionChecklistItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(MissionChecklistItem::class)->orderBy('position');
    }

    /**
     * @return HasMany<MissionTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(MissionTask::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<TimeEntry, $this>
     */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->orderBy('worked_on')->orderBy('id');
    }

    /**
     * @return HasMany<TimeSheet, $this>
     */
    public function timeSheets(): HasMany
    {
        return $this->hasMany(TimeSheet::class)->orderByDesc('year')->orderByDesc('month');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<InterventionReport, $this>
     */
    public function interventionReports(): HasMany
    {
        return $this->hasMany(InterventionReport::class)->orderByDesc('intervened_on');
    }

    /**
     * @return HasMany<AcceptanceReport, $this>
     */
    public function acceptanceReports(): HasMany
    {
        return $this->hasMany(AcceptanceReport::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<MissionSheet, $this>
     */
    public function sheets(): HasMany
    {
        return $this->hasMany(MissionSheet::class)->orderBy('id');
    }

    /**
     * What came out of the mission and must stay: it can no longer be deleted. The foreign keys
     * of these tables refuse it too.
     *
     * @return list<string> keys of missions.delete.blockers
     */
    public function deletionBlockers(): array
    {
        return array_keys(array_filter([
            'time_sheets' => $this->timeSheets()->exists(),
            'intervention_reports' => $this->interventionReports()->exists(),
            'acceptance_reports' => $this->acceptanceReports()->exists(),
            'sheets' => $this->sheets()->exists(),
            'invoices' => $this->invoices()->exists(),
        ]));
    }

    public function makesClient(): bool
    {
        return $this->status !== MissionStatus::Cancelled && ($this->wasRecentlyCreated || $this->wasChanged('status'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MissionStatus::class,
            'starts_on' => 'immutable_date',
            'planned_end_on' => 'immutable_date',
            'ended_on' => 'immutable_date',
            'daily_rate' => AsBigDecimal::class,
        ];
    }
}
