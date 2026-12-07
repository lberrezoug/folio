<?php

namespace App\Support\Layouts\Free;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * JSON column of a free design: validated on the way in (an invalid design is never stored),
 * and null on the way out when the stored value no longer passes the checks.
 *
 * @implements CastsAttributes<FreeDesign|null, FreeDesign|array<array-key, mixed>|null>
 */
final class FreeDesignCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?FreeDesign
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return FreeDesign::tryFrom(json_decode($value, true));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $design = $value instanceof FreeDesign ? $value : FreeDesign::from($value);

        return json_encode($design->toArray(), JSON_THROW_ON_ERROR);
    }
}
