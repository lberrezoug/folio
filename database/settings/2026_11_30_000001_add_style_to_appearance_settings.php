<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Glass look by default, with the blue of the website.
        $this->migrator->add('appearance.style', 'glass');
        $this->migrator->add('appearance.accent', 'blue');
    }
};
