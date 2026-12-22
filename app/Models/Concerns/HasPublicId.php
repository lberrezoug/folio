<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Stable identifier given outside Folio (API) instead of the numeric key.
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function (self $model): void {
            // Already set on a mission prepared through the API: its client knows the identifier.
            if ($model->getAttribute('public_id') === null) {
                $model->setAttribute('public_id', (string) Str::uuid());
            }
        });
    }

    public function initializeHasPublicId(): void
    {
        $this->attributes['public_id'] ??= null;
    }
}
