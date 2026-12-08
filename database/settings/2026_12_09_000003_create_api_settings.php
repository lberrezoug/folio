<?php

use Illuminate\Support\Str;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('api.enabled', false);
        $this->migrator->add('api.dataset_id', (string) Str::uuid());
    }
};
