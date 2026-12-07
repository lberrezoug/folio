<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('identity', function ($group): void {
            $group->add('accent_color', '#B4622D');
            $group->add('document_theme', 'cabinet');
            $group->add('footer_text', null);
            $group->add('legal_mentions', null);
        });
    }
};
