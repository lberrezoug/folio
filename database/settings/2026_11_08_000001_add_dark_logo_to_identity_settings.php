<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('identity', function ($group): void {
            $group->add('logo_dark_path', null);
        });
    }
};
