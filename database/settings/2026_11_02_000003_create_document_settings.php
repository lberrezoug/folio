<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('documents', function ($group): void {
            $group->add('quote_prefix', 'DEV');
            $group->add('proforma_prefix', 'PRO');
            $group->add('invoice_prefix', 'FAC');
            $group->add('credit_note_prefix', 'AV');
            $group->add('contract_prefix', 'CTR');
            $group->add('quote_validity_days', 30);
            $group->add('payment_term_days', 30);
            $group->add('deposit_percent', 40);
        });
    }
};
