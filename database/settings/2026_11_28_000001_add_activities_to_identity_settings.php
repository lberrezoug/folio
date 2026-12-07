<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // The existing free-text activity stays as the label shown on documents.
        $this->migrator->add('identity.main_activity', null);
        $this->migrator->add('identity.secondary_activities', []);
    }
};
