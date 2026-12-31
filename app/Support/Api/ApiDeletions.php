<?php

namespace App\Support\Api;

use App\Actions\Missions\DeleteMission;
use App\Exceptions\MissionException;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Mission;
use App\Models\MissionTask;
use Illuminate\Support\Facades\DB;

/**
 * What the API may delete: missions and tasks, under the rules of the panel. Each deletion counts
 * against the daily limit of the token. To call inside ApiActions::run().
 */
final class ApiDeletions
{
    private const ATTEMPTS = 3;

    public function __construct(private readonly ApiActions $actions, private readonly DeleteMission $missions) {}

    /**
     * @param  string  $seen  "revision" the client read before it decided
     * @return int minutes of work deleted with the mission
     */
    public function mission(ApiToken $token, Mission $mission, string $seen): int
    {
        try {
            return DB::transaction(function () use ($token, $mission, $seen): int {
                $minutes = $this->missions->handle($mission, function (Mission $current) use ($token, $seen): void {
                    $this->ensureShared($current);

                    if (! hash_equals(ApiRevision::of($current), $seen)) {
                        ApiResponse::abort(409, 'changed_since', 'This record changed since the revision you sent. Read it again.');
                    }

                    $this->actions->count($token);
                });
                $this->log($token, $mission, 'api mission deleted', 'Mission supprimée par l\'API', ['mission' => $mission->title, 'minutes' => $minutes]);

                return $minutes;
            }, self::ATTEMPTS);
        } catch (MissionException) {
            ApiResponse::abort(409, 'invalid_state', 'This mission has a time sheet, a report, an acceptance report, a mission sheet or an invoice: it cannot be deleted.');
        }
    }

    /**
     * The time entered on the task stays on the mission.
     */
    public function task(ApiToken $token, MissionTask $task): void
    {
        DB::transaction(function () use ($token, $task): void {
            $mission = Mission::query()->lockForUpdate()->findOrFail($task->mission_id);
            $current = $mission->tasks()->findOrFail($task->id);
            $this->ensureShared($mission);
            ApiTasks::ensureOpen($mission);
            $this->actions->count($token);
            $current->delete();
            $this->log($token, $mission, 'api task deleted', 'Tâche supprimée par l\'API', ['task' => $current->title]);
        }, self::ATTEMPTS);
    }

    /**
     * Again under the lock: the owner may have withdrawn the company since the record was found.
     */
    private function ensureShared(Mission $mission): void
    {
        if (Company::query()->find($mission->company_id)?->isSharedByApi() !== true) {
            ApiResponse::abort(404, 'not_found', 'Not found.');
        }
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(ApiToken $token, Mission $mission, string $event, string $description, array $details): void
    {
        activity('crm')->performedOn($mission)->causedByAnonymous()->event($event)
            ->withProperties(['token_id' => $token->id, 'token' => $token->name, ...$details])
            ->log($description);
    }
}
