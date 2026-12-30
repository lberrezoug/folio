<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('api.daily_actions', 50);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('api.daily_actions');
    }
};
