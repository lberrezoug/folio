<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A record the API no longer returns, so that a client can remove its copy.
 *
 * @property string $type
 * @property string $public_id
 * @property string $reason
 * @property CarbonImmutable $removed_at
 */
class ApiRemoval extends Model
{
    public const DELETED = 'deleted';

    public const WITHDRAWN = 'withdrawn';

    public $timestamps = false;

    protected $guarded = [];

    public static function record(string $type, string $publicId, string $reason): void
    {
        self::query()->updateOrCreate(
            ['type' => $type, 'public_id' => $publicId],
            ['reason' => $reason, 'removed_at' => now()],
        );
    }

    public static function forget(string $type, string $publicId): void
    {
        self::query()->where('type', $type)->where('public_id', $publicId)->delete();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['removed_at' => 'immutable_datetime'];
    }
}
