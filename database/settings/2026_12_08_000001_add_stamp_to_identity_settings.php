<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Null: no stamp or signature image; documents print as before.
        $this->migrator->add('identity.stamp_path', null);
    }
};
