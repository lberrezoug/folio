<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('tax', function ($group): void {
            $group->add('annual_revenue_ceiling', '5000000.00');
            $group->add('ifu_rate', '0.5');
            $group->add('ifu_minimum', '10000.00');
        });
    }
};
