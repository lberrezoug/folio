<?php

namespace App\Models;

use App\Enums\ApiAbility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token of the API. Created and revoked through App\Support\Api\ApiTokens only.
 *
 * @property list<string> $abilities
 * @property list<string>|null $allowed_ips
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property int $created_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $actions_on day of the count below
 * @property int $actions_count
 * @property-read User|null $creator
 */
class ApiToken extends Model
{
    protected $hidden = ['token_hash'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function can(ApiAbility $ability): bool
    {
        return in_array($ability->value, $this->abilities, true);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'actions_on' => 'immutable_date',
            'allowed_ips' => 'array',
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
