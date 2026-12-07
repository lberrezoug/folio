<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // The quote sending e-mail is now the "envoi-devis" template (Twig).
        $this->migrator->delete('documents.sales_email_subject');
        $this->migrator->delete('documents.sales_email_body');
    }
};
