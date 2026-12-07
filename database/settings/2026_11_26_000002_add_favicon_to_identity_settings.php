<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Empty: the logo is used as favicon until one is uploaded.
        $this->migrator->add('identity.favicon_path', null);
    }
};
