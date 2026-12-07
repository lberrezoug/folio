<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Specification: prospects with no contact for 3 years are anonymized.
        $this->migrator->add('compliance.prospect_retention_months', 36);
    }
};
