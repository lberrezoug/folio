<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Stable identifier given outside Folio (read-only API) instead of the numeric key.
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function (self $model): void {
            $model->setAttribute('public_id', (string) Str::uuid());
        });
    }

    public function initializeHasPublicId(): void
    {
        $this->attributes['public_id'] ??= null;
    }
}
