<?php

namespace App\Settings;

use Brick\Math\BigDecimal;
use Spatie\LaravelSettings\Settings;

/**
 * Revenue ceiling and IFU (single flat-rate tax). Values stored as decimal strings
 * so as never to go through a float; read via the BigDecimal methods.
 */
class TaxSettings extends Settings
{
    /** Annual ceiling of collected revenue, in DA. */
    public string $annual_revenue_ceiling;

    /** IFU rate as a percentage (0.5 = 0.5%). */
    public string $ifu_rate;

    /** Annual IFU minimum, in DA. */
    public string $ifu_minimum;

    public static function group(): string
    {
        return 'tax';
    }

    public function annualRevenueCeiling(): BigDecimal
    {
        return BigDecimal::of($this->annual_revenue_ceiling);
    }

    public function ifuRate(): BigDecimal
    {
        return BigDecimal::of($this->ifu_rate);
    }

    public function ifuMinimum(): BigDecimal
    {
        return BigDecimal::of($this->ifu_minimum);
    }
}
