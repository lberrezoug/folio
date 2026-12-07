<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Models\Concerns\LogsModelActivity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Factories\OpportunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Relaticle\Flowforge\Services\DecimalPosition;

/**
 * Sales opportunity, Kanban card. The position (Flowforge) is
 * recalculated to the end of the column when the stage changes outside the Kanban.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $contact_id
 * @property int $pipeline_stage_id
 * @property string $title
 * @property BigDecimal|null $estimated_amount
 * @property int $probability
 * @property string|null $position
 * @property string|null $next_action
 * @property CarbonImmutable|null $next_action_date
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read PipelineStage $stage
 */
#[Fillable([
    'company_id', 'contact_id', 'pipeline_stage_id', 'title', 'estimated_amount',
    'probability', 'position', 'next_action', 'next_action_date',
])]
class Opportunity extends Model
{
    /** @use HasFactory<OpportunityFactory> */
    use HasFactory, LogsModelActivity, SoftDeletes;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    protected static function booted(): void
    {
        static::saving(function (self $opportunity): void {
            if ($opportunity->isDirty('pipeline_stage_id') && ! $opportunity->isDirty('position')) {
                $opportunity->position = static::nextPositionIn($opportunity->pipeline_stage_id);
            }
        });
    }

    public static function nextPositionIn(int|string $stageId): string
    {
        $last = static::withTrashed()
            ->where('pipeline_stage_id', $stageId)
            ->whereNotNull('position')
            ->max('position');

        return $last === null
            ? DecimalPosition::forEmptyColumn()
            : DecimalPosition::after(DecimalPosition::normalize($last));
    }

    /**
     * Advances the opportunity to the given stage, never moving it back:
     * an opportunity already further along (or lost) stays where it is.
     */
    public function advanceTo(?PipelineStage $stage): void
    {
        if ($stage === null || $this->stage->sort_order >= $stage->sort_order) {
            return;
        }

        $this->update(['pipeline_stage_id' => $stage->id]);
    }

    /**
     * Amount weighted by probability, for the weighted pipeline.
     */
    public function weightedAmount(): ?BigDecimal
    {
        return $this->estimated_amount
            ?->multipliedBy($this->probability)
            ->dividedBy(100, 2, RoundingMode::HalfUp);
    }

    /**
     * Next action due today or overdue, excluding lost stages.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActionDue(Builder $query, ?CarbonImmutable $today = null): Builder
    {
        return $query
            ->whereNotNull('next_action_date')
            ->whereDate('next_action_date', '<=', ($today ?? CarbonImmutable::today())->toDateString())
            ->whereHas('stage', fn (Builder $stage) => $stage->where('is_lost', false));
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
     * @return BelongsTo<PipelineStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pipeline_stage_id' => 'integer',
            'estimated_amount' => AsBigDecimal::class,
            'probability' => 'integer',
            'next_action_date' => 'immutable_date',
        ];
    }
}
