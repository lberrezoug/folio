<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Database\Factories\PipelineStageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sales pipeline stage (Kanban column). A "won" stage counts
 * as a signed deal; a "lost" stage removes the opportunity from today's actions.
 *
 * @property int $id
 * @property string $name
 * @property int $sort_order
 * @property string $color
 * @property bool $is_won
 * @property bool $is_lost
 */
#[Fillable(['name', 'sort_order', 'color', 'is_won', 'is_lost'])]
class PipelineStage extends Model
{
    /** @use HasFactory<PipelineStageFactory> */
    use HasFactory, LogsModelActivity;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    protected static function booted(): void
    {
        // A new stage is placed in last position.
        static::creating(function (self $stage): void {
            if (! $stage->sort_order) {
                $stage->sort_order = (int) static::query()->max('sort_order') + 1;
            }
        });
    }

    /**
     * Opportunities of the stage, including deleted ones (they block deleting the stage).
     *
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class)->withTrashed();
    }

    /**
     * Stage of a signed quote: the first won stage ("signed" by default).
     * Identified by its position and not by its label, which stays editable.
     */
    public static function signed(): ?self
    {
        return static::query()->ordered()->where('is_won', true)->first();
    }

    /**
     * Stage of a sent quote: the last open stage before the first
     * won stage ("proposal sent" by default).
     */
    public static function proposalSent(): ?self
    {
        $signed = static::signed();

        return static::query()
            ->where('is_won', false)
            ->where('is_lost', false)
            ->when($signed, fn (Builder $query) => $query->where('sort_order', '<', $signed->sort_order))
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Stage of a fully paid deal: the last won stage ("paid" by default).
     */
    public static function paid(): ?self
    {
        return static::query()->where('is_won', true)->orderByDesc('sort_order')->orderByDesc('id')->first();
    }

    /**
     * Stage of an invoiced deal: the won stage preceding "paid"
     * ("invoiced" by default).
     */
    public static function invoiced(): ?self
    {
        $paid = static::paid();

        return static::query()
            ->where('is_won', true)
            ->when($paid, fn (Builder $query) => $query->where('sort_order', '<', $paid->sort_order))
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
        ];
    }
}
