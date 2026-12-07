<?php

namespace App\Models;

use App\Enums\ChecklistPhase;
use Carbon\CarbonImmutable;
use Database\Factories\MissionChecklistItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $mission_id
 * @property ChecklistPhase $phase
 * @property int $position
 * @property string $label
 * @property CarbonImmutable|null $checked_at
 * @property-read Mission $mission
 */
#[Fillable(['phase', 'position', 'label'])]
class MissionChecklistItem extends Model
{
    /** @use HasFactory<MissionChecklistItemFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phase' => ChecklistPhase::class,
            'position' => 'integer',
            'checked_at' => 'immutable_datetime',
        ];
    }
}
