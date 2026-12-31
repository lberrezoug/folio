<?php

namespace App\Support\Api;

use App\Enums\MissionStatus;
use App\Enums\SalesDocumentStatus;
use App\Enums\TaskStatus;
use App\Models\ApiTaskReference;
use App\Models\ApiToken;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tasks written by the API: added to any mission, prepared ones included, and changed, whoever
 * wrote them. The permission of the token is the only limit.
 */
final class ApiTasks
{
    private const ATTEMPTS = 3;

    /** State returned for a known reference whose task was deleted in Folio. */
    private const DELETED = 'deleted';

    /**
     * Adds the tasks whose reference is new to this mission, all of them or none. The others are
     * returned as they are. Null when the mission is gone.
     *
     * @param  list<array{title: string, reference: string}>  $tasks  references all different
     * @return array{tasks: list<array{id: string, title: string|null, external_reference: string, status: string}>, added: int}|null
     */
    public function add(ApiToken $token, string $missionId, array $tasks): ?array
    {
        // Outside the transaction: InnoDB would freeze what it sees at this first read, before the lock.
        $quoteId = PreparedMission::query()->where('public_id', $missionId)->value('sales_document_id');

        return DB::transaction(function () use ($token, $missionId, $quoteId, $tasks): ?array {
            $mission = $this->lock($missionId, $quoteId);

            if ($mission === null) {
                return null;
            }

            // Read under the lock: a simultaneous request for this mission waits above.
            $known = ApiTaskReference::query()->where('mission_public_id', $mission->public_id)
                ->whereIn('reference', array_column($tasks, 'reference'))->get()->keyBy('reference');
            $new = array_values(array_filter($tasks, fn (array $task): bool => ! $known->has($task['reference'])));

            if ($new !== []) {
                self::ensureOpen($mission);
                $known = $known->union($this->create($token, $mission, $new));
            }

            $current = $this->current($mission);

            return [
                'tasks' => array_map(function (array $task) use ($known, $current): array {
                    $id = $known[$task['reference']]->task_public_id;

                    return [
                        'id' => $id,
                        'title' => $current[$id]['title'] ?? null,
                        'external_reference' => $task['reference'],
                        'status' => $current[$id]['status'] ?? self::DELETED,
                    ];
                }, $tasks),
                'added' => count($new),
            ];
        }, self::ATTEMPTS);
    }

    /**
     * @param  array<string, mixed>  $changes  among title, status, due_on and done_on
     */
    public function change(ApiToken $token, MissionTask $task, array $changes): MissionTask
    {
        return DB::transaction(function () use ($token, $task, $changes): MissionTask {
            $mission = Mission::query()->lockForUpdate()->findOrFail($task->mission_id);
            $current = $mission->tasks()->findOrFail($task->id);
            self::ensureOpen($mission);

            $before = $this->values($current);
            $current->fill($changes);

            if (($changes['done_on'] ?? null) !== null && $current->status !== TaskStatus::Done) {
                ApiResponse::abort(422, 'invalid_parameter', 'done_on can be given only for a task that is done.');
            }

            if ($current->isDirty()) {
                $current->save();
                $after = $this->values($current);
                $changed = array_keys(array_diff_assoc($after, $before));
                $this->log($token, $mission, 'api task edited', 'Tâche modifiée par l\'API', [
                    'task' => $before['title'],
                    'from' => array_intersect_key($before, array_flip($changed)),
                    'to' => array_intersect_key($after, array_flip($changed)),
                ]);
            }

            return $current->setRelation('mission', $mission);
        });
    }

    /**
     * Puts the tasks in the given order. Null when the mission is gone.
     *
     * @param  list<string>  $order  identifier of every task of the mission, once each
     * @return list<array{id: string, title: string, external_reference: string|null, status: string}>|null
     */
    public function reorder(ApiToken $token, string $missionId, array $order): ?array
    {
        $quoteId = PreparedMission::query()->where('public_id', $missionId)->value('sales_document_id');

        return DB::transaction(function () use ($token, $missionId, $quoteId, $order): ?array {
            $mission = $this->lock($missionId, $quoteId);

            if ($mission === null) {
                return null;
            }

            self::ensureOpen($mission);
            $current = $this->current($mission);

            if (count($order) !== count($current) || array_diff(array_keys($current), $order) !== []) {
                ApiResponse::abort(409, 'changed_since', 'tasks must hold every task of the mission, once each. Read them again.');
            }

            if (array_keys($current) !== $order) {
                $this->place($mission, $order);
                $this->log($token, $mission instanceof Mission ? $mission : $mission->quote, 'api tasks reordered', 'Tâches réordonnées par l\'API', []);
            }

            $references = ApiTaskReference::query()->where('mission_public_id', $mission->public_id)->pluck('reference', 'task_public_id');

            return array_map(fn (string $id): array => [
                'id' => $id, 'title' => $current[$id]['title'], 'external_reference' => $references[$id] ?? null, 'status' => $current[$id]['status'],
            ], $order);
        }, self::ATTEMPTS);
    }

    /**
     * @param  list<string>  $order
     */
    private function place(Mission|PreparedMission $mission, array $order): void
    {
        if ($mission instanceof PreparedMission) {
            $tasks = array_column($mission->tasks, null, 'id');
            $mission->update(['tasks' => array_map(fn (string $id): array => $tasks[$id], $order)]);

            return;
        }

        $positions = array_flip($order);

        foreach ($mission->tasks()->get() as $task) {
            $task->update(['position' => $positions[$task->public_id]]);
        }
    }

    /**
     * The quote first, as everywhere: it may be accepted at this very moment, which turns the
     * preparation into a mission with the same identifier.
     */
    private function lock(string $missionId, ?int $quoteId): Mission|PreparedMission|null
    {
        if ($quoteId !== null) {
            $quote = SalesDocument::query()->lockForUpdate()->find($quoteId);
            $prepared = PreparedMission::query()->where('public_id', $missionId)->lockForUpdate()->first();

            if ($quote !== null && $prepared !== null) {
                return $prepared->setRelation('quote', $quote);
            }
        }

        return Mission::query()->where('public_id', $missionId)->lockForUpdate()->first();
    }

    public static function ensureOpen(Mission|PreparedMission $mission): void
    {
        if ($mission instanceof PreparedMission) {
            if ($mission->quote->status === SalesDocumentStatus::Refused) {
                ApiResponse::abort(409, 'invalid_state', 'The quote of this mission was refused.');
            }
        } elseif (in_array($mission->status, [MissionStatus::Closed, MissionStatus::Cancelled], true)) {
            ApiResponse::abort(409, 'invalid_state', 'This mission is closed or cancelled.');
        }
    }

    /**
     * @param  non-empty-list<array{title: string, reference: string}>  $tasks
     * @return Collection<string, ApiTaskReference>
     */
    private function create(ApiToken $token, Mission|PreparedMission $mission, array $tasks): Collection
    {
        $references = new Collection;
        $waiting = [];
        $position = $mission instanceof Mission ? (int) $mission->tasks()->max('position') : 0;

        foreach ($tasks as $task) {
            $id = (string) Str::uuid();
            $reference = (new ApiTaskReference)->forceFill([
                'mission_public_id' => $mission->public_id, 'reference' => $task['reference'], 'task_public_id' => $id, 'token_name' => $token->name,
            ]);
            $reference->save();
            $references->put($task['reference'], $reference);

            if ($mission instanceof Mission) {
                $mission->tasks()->make(['title' => $task['title'], 'position' => ++$position])
                    ->forceFill(['public_id' => $id, 'api_token_name' => $token->name])->save();
            } else {
                $waiting[] = ['id' => $id, 'title' => $task['title'], 'token' => $token->name];
            }
        }

        if ($mission instanceof PreparedMission) {
            $mission->update(['tasks' => [...$mission->tasks, ...$waiting]]);
        }

        $this->log($token, $mission instanceof Mission ? $mission : $mission->quote, 'api tasks added', 'Tâches ajoutées par l\'API', [
            'tasks' => array_column($tasks, 'title'),
        ]);

        return $references;
    }

    /**
     * Title and state of the tasks of the mission, by public identifier.
     *
     * @return array<string, array{title: string, status: string}>
     */
    private function current(Mission|PreparedMission $mission): array
    {
        if ($mission instanceof PreparedMission) {
            return array_map(fn (array $task): array => ['title' => $task['title'], 'status' => TaskStatus::Todo->value], array_column($mission->tasks, null, 'id'));
        }

        return $mission->tasks()->get()->mapWithKeys(fn (MissionTask $task): array => [
            $task->public_id => ['title' => $task->title, 'status' => $task->status->value],
        ])->all();
    }

    /**
     * @return array{title: string, status: string, due_on: string|null, done_on: string|null}
     */
    private function values(MissionTask $task): array
    {
        return [
            'title' => $task->title,
            'status' => $task->status->value,
            'due_on' => $task->due_on?->toDateString(),
            'done_on' => $task->done_on?->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(ApiToken $token, Model $subject, string $event, string $description, array $details): void
    {
        activity('crm')->performedOn($subject)->causedByAnonymous()->event($event)
            ->withProperties(['token_id' => $token->id, 'token' => $token->name, ...$details])
            ->log($description);
    }
}
