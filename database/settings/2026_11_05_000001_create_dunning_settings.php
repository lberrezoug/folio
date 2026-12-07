<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Schedule of docs/sales-kit.md ("Reminder schedule").
        $this->migrator->add('dunning.steps', [
            ['days' => 1, 'template_key' => 'relance-1-j1', 'channel' => 'email'],
            ['days' => 15, 'template_key' => 'relance-2-j15', 'channel' => 'email'],
            ['days' => 30, 'template_key' => 'mise-en-demeure', 'channel' => 'letter'],
        ]);
    }
};
