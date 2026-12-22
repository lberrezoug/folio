<?php

namespace App\Models\Concerns;

use App\Models\ApiReference;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Records an API client can create under its own reference.
 */
trait HasApiReference
{
    /**
     * @return HasOne<ApiReference, $this>
     */
    public function apiReference(): HasOne
    {
        return $this->hasOne(ApiReference::class, 'public_id', 'public_id')->where('type', $this->apiType());
    }
}
