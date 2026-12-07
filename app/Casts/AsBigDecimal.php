<?php

namespace App\Casts;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Amount in DA (decimal(14,2) column) exposed as BigDecimal. Floats are
 * rejected on write; an amount with more than 2 decimals throws an exception
 * instead of being silently rounded.
 *
 * Input is checked at runtime (forms, user input): it stays `mixed`.
 *
 * @implements CastsAttributes<BigDecimal|null, mixed>
 */
class AsBigDecimal implements CastsAttributes, ComparesCastableAttributes, SerializesCastableAttributes
{
    private const SCALE = 2;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?BigDecimal
    {
        if ($value === null) {
            return null;
        }

        // SQLite (tests) may return a float for a decimal column; MariaDB returns a string.
        return BigDecimal::of(is_float($value) ? number_format($value, self::SCALE, '.', '') : (string) $value)
            ->toScale(self::SCALE);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_float($value)) {
            throw new InvalidArgumentException("The amount [{$key}] must not be a float.");
        }

        if (! $value instanceof BigNumber && ! is_string($value) && ! is_int($value)) {
            throw new InvalidArgumentException("The amount [{$key}] must be a BigDecimal, a string or an integer.");
        }

        return (string) BigDecimal::of($value)->toScale(self::SCALE, RoundingMode::Unnecessary);
    }

    /**
     * Value comparison for change detection: SQLite returns
     * `1000` where the cast writes `1000.00`, which must not count as
     * a modification (a frozen document would reject it).
     */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        if ($firstValue === null || $secondValue === null) {
            return $firstValue === $secondValue;
        }

        return $this->get($model, $key, $firstValue, [])?->isEqualTo((string) $this->get($model, $key, $secondValue, [])) ?? false;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof BigDecimal ? (string) $value : null;
    }
}
