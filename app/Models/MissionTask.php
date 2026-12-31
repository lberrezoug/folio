<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Database\Factories\MissionTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Task of a mission. Switching to "faite" dates the completion (today,
 * unless a date is entered); it is what the weekly progress update reads.
 *
 * @property int $id
 * @property int $mission_id
 * @property string $title
 * @property TaskStatus $status
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $done_on
 * @property int $position
 * @property string $public_id
 * @property string|null $api_token_name token that added the task, null for one written by hand
 * @property-read Mission $mission
 * @property-read ApiTaskReference|null $apiReference
 */
#[Fillable(['title', 'status', 'due_on', 'done_on', 'position'])]
class MissionTask extends Model
{
    /** @use HasFactory<MissionTaskFactory> */
    use HasFactory, HasPublicId;

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
        'status' => 'todo',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $task): void {
            if ($task->status !== TaskStatus::Done) {
                $task->done_on = null;
            } elseif ($task->done_on === null) {
                $task->done_on = CarbonImmutable::today();
            }
        });

        // The API clients look for changed missions by date.
        $touch = fn (self $task) => Mission::query()->whereKey($task->mission_id)->update(['updated_at' => now()]);
        static::saved($touch);
        static::deleted($touch);

        // Not told for the tasks of a deleted mission: the clients remove them with it.
        static::deleted(function (self $task): void {
            // Tasks read together (table of a mission) come without it.
            $task->loadMissing('mission.company');

            if ($task->mission->company->api_shared_at !== null) {
                ApiRemoval::record('task', $task->public_id, ApiRemoval::DELETED);
            }
        });
    }

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return HasOne<ApiTaskReference, $this>
     */
    public function apiReference(): HasOne
    {
        return $this->hasOne(ApiTaskReference::class, 'task_public_id', 'public_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'due_on' => 'immutable_date',
            'done_on' => 'immutable_date',
            'position' => 'integer',
        ];
    }
}
