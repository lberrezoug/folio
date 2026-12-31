<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiAbility;
use App\Enums\TaskStatus;
use App\Models\ApiToken;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\PreparedMission;
use App\Support\Api\ApiActions;
use App\Support\Api\ApiDeletions;
use App\Support\Api\ApiDrafts;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiResponse;
use App\Support\Api\ApiTasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Tasks of the missions of shared companies (permission tasks:write). A token with drafts:write
 * alone changes the state of the tasks of a mission prepared through the API, nothing else.
 */
class TaskController extends WriteController
{
    private const MAX_TASKS = 100;

    /** Longest list to put in order. */
    private const MAX_ORDER = 1000;

    private const FIELDS = ['title', 'status', 'due_on', 'done_on'];

    public function store(Request $request, ApiTasks $tasks, string $mission): JsonResponse
    {
        $input = ApiInput::read($request, ['tasks']);
        $given = [];

        foreach ($input->items('tasks', self::MAX_TASKS, ['title', 'external_reference']) as $item) {
            $task = ['title' => $item->line('title'), 'reference' => $item->reference('external_reference')];

            if (in_array($task['reference'], array_column($given, 'reference'), true)) {
                $item->invalid('external_reference', 'different for each task');
            }

            $given[] = $task;
        }

        $result = $this->isShared($mission) ? $tasks->add($this->token($request), $mission, $given) : null;

        return $result === null
            ? ApiResponse::notFound()
            : new JsonResponse(['data' => $result['tasks']], $result['added'] > 0 ? 201 : 200);
    }

    public function reorder(Request $request, ApiTasks $tasks, string $mission): JsonResponse
    {
        $input = ApiInput::read($request, ['tasks']);
        $order = array_map(Str::lower(...), $input->lines('tasks', self::MAX_ORDER, 36));

        if (count(array_unique($order)) !== count($order)) {
            $input->invalid('tasks', 'a list without repetition');
        }

        $result = $this->isShared($mission) ? $tasks->reorder($this->token($request), $mission, $order) : null;

        return $result === null ? ApiResponse::notFound() : new JsonResponse(['data' => $result]);
    }

    public function destroy(Request $request, ApiActions $actions, ApiDeletions $deletions, string $task): JsonResponse
    {
        $found = MissionTask::query()->where('public_id', $task)
            ->whereHas('mission.company', $this->shared(...))->first();

        if ($found === null) {
            return $this->waiting($task);
        }

        $token = $this->token($request);
        $actions->run($token, fn () => $deletions->task($token, $found));

        return $this->respond(['id' => $found->public_id, 'status' => 'deleted'], 200);
    }

    public function update(Request $request, ApiTasks $tasks, ApiDrafts $drafts, string $task): JsonResponse
    {
        $token = $this->token($request);
        $change = $token->can(ApiAbility::TaskWrites)
            ? $this->changes($request, $tasks, $token)
            : $this->state($request, $drafts, $token);

        if (! Str::isUuid($task)) {
            return ApiResponse::notFound();
        }

        $found = MissionTask::query()->where('public_id', $task)
            ->whereHas('mission.company', $this->shared(...))->first();

        if ($found !== null) {
            return $this->respond(ApiPayload::task($change($found)), 200);
        }

        return $this->waiting($task);
    }

    /** A mission that exists, or is still prepared on a quote. */
    private function isShared(string $mission): bool
    {
        return Str::isUuid($mission) && (
            Mission::query()->where('public_id', $mission)->whereHas('company', $this->shared(...))->exists()
            || PreparedMission::query()->where('public_id', $mission)->whereHas('quote.company', $this->shared(...))->exists()
        );
    }

    private function waiting(string $task): JsonResponse
    {
        // Identifier given out by a preparation: the task exists only with its mission.
        $waiting = Str::isUuid($task) && PreparedMission::query()->where('tasks', 'like', '%'.Str::lower($task).'%')
            ->whereHas('quote.company', $this->shared(...))->exists();

        return $waiting
            ? ApiResponse::error(409, 'invalid_state', 'The mission is not created yet: its quote is not accepted.')
            : ApiResponse::notFound();
    }

    /**
     * @return callable(MissionTask): MissionTask
     */
    private function changes(Request $request, ApiTasks $tasks, ApiToken $token): callable
    {
        $input = ApiInput::read($request, self::FIELDS);
        $input->requireOneOf(self::FIELDS);
        $changes = $input->present([
            'title' => fn (): string => $input->line('title'),
            'status' => fn (): TaskStatus => $this->status($input),
            'due_on' => fn (): ?string => $input->optionalDate('due_on'),
            'done_on' => fn (): ?string => $input->optionalDate('done_on'),
        ]);

        return fn (MissionTask $task): MissionTask => $tasks->change($token, $task, $changes);
    }

    /**
     * @return callable(MissionTask): MissionTask
     */
    private function state(Request $request, ApiDrafts $drafts, ApiToken $token): callable
    {
        $status = $this->status(ApiInput::read($request, ['status']));

        return fn (MissionTask $task): MissionTask => $drafts->taskStatus($token, $task, $status);
    }

    private function status(ApiInput $input): TaskStatus
    {
        return TaskStatus::from($input->choice('status', array_column(TaskStatus::cases(), 'value')));
    }
}
