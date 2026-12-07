<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Compliance (law 18-07): a prospect with no interaction for this duration is
 * flagged "to anonymize" by the daily task.
 */
class ComplianceSettings extends Settings
{
    public int $prospect_retention_months;

    public static function group(): string
    {
        return 'compliance';
    }
}
