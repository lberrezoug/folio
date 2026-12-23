<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('api.share_all', false);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('api.share_all');
    }
};
