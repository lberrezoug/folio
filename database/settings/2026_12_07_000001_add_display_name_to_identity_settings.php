<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Null: the header of the documents prints the first and last name.
        $this->migrator->add('identity.display_name', null);
    }
};
