<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Null: the "cgp" template is attached to quotes, as before.
        $this->migrator->add('documents.terms_file_path', null);
    }
};
