<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * External reference given by an API client to a task it added. Unique per mission, and kept when
 * the task is deleted: a repeated request never adds it twice.
 *
 * @property int $id
 * @property string $mission_public_id also that of a mission still prepared
 * @property string $reference
 * @property string $task_public_id
 * @property string $token_name
 */
class ApiTaskReference extends Model
{
    protected $guarded = ['*'];
}
