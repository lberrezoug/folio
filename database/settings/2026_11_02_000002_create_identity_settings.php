<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('identity', function ($group): void {
            foreach (['first_name', 'last_name', 'activity', 'address', 'phone', 'email', 'website', 'ae_card_number', 'bank_name', 'logo_path'] as $property) {
                $group->add($property, null);
            }

            $group->addEncrypted('nif', null);
            $group->addEncrypted('rib', null);
            $group->add('primary_color', '#4f46e5');
        });
    }
};
