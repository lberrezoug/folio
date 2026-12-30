<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * External reference given by an API client to a record it created. Unique per type, and kept
 * when the record is deleted: a repeated request never creates it twice.
 *
 * @property int $id
 * @property string $type
 * @property string $reference
 * @property string $public_id
 * @property string $token_name
 * @property string|null $target public identifier of the record the request was about, if not its own
 */
class ApiReference extends Model
{
    protected $guarded = ['*'];
}
