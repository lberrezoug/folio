<?php

namespace App\Models;

use App\Enums\TimeSheetStatus;
use App\Exceptions\LockedDocumentException;
use Carbon\CarbonImmutable;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Time spent on a mission, in minutes (one day at most per entry).
 *
 * @property int $id
 * @property int $mission_id
 * @property int|null $mission_task_id
 * @property CarbonImmutable $worked_on
 * @property int $minutes
 * @property string $description
 * @property int|null $time_sheet_id
 * @property-read Mission $mission
 * @property-read MissionTask|null $task
 */
#[Fillable(['mission_task_id', 'worked_on', 'minutes', 'description'])]
class TimeEntry extends Model
{
    /** @use HasFactory<TimeEntryFactory> */
    use HasFactory;

    public const MAX_MINUTES = 1440;

    protected static function booted(): void
    {
        static::saving(function (self $entry): void {
            if ($entry->minutes < 1 || $entry->minutes > self::MAX_MINUTES) {
                throw ValidationException::withMessages(['minutes' => 'La durée va de 1 minute à 24 heures.']);
            }

            if ($entry->mission_task_id !== null
                && (int) MissionTask::query()->whereKey($entry->mission_task_id)->value('mission_id') !== $entry->mission_id) {
                throw ValidationException::withMessages(['mission_task_id' => 'La tâche appartient à une autre mission.']);
            }

            if (! $entry->exists || $entry->isDirty('worked_on')) {
                $month = $entry->worked_on;

                if (TimeSheet::query()
                    ->where('mission_id', $entry->mission_id)
                    ->where('year', $month->year)
                    ->where('month', $month->month)
                    ->where('status', TimeSheetStatus::Validated->value)
                    ->exists()) {
                    throw ValidationException::withMessages(['worked_on' => 'Le relevé de ce mois est déjà validé : ce temps ne pourrait pas être facturé.']);
                }

                // A time entry moved out of the month of its draft time sheet leaves it.
                if ($entry->exists && $entry->time_sheet_id !== null) {
                    $entry->time_sheet_id = null;
                }
            }
        });

        $locked = function (self $entry): void {
            $sheetId = $entry->getOriginal('time_sheet_id');

            if ($sheetId !== null && TimeSheet::query()->whereKey($sheetId)->where('status', TimeSheetStatus::Validated->value)->exists()) {
                throw LockedDocumentException::locked('Ce temps, rattaché à un relevé validé,');
            }
        };

        static::updating($locked);
        static::deleting($locked);
    }

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return BelongsTo<MissionTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(MissionTask::class, 'mission_task_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mission_id' => 'integer',
            'worked_on' => 'immutable_date',
            'minutes' => 'integer',
            'time_sheet_id' => 'integer',
        ];
    }
}
