<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Disabled until the owner fills Settings > E-mail entrant.
        $this->migrator->add('inbound_mail.enabled', false);
        $this->migrator->add('inbound_mail.use_smtp_account', true);
        $this->migrator->add('inbound_mail.host', null);
        $this->migrator->add('inbound_mail.port', 993);
        $this->migrator->add('inbound_mail.username', null);
        $this->migrator->addEncrypted('inbound_mail.password', null);
        $this->migrator->add('inbound_mail.folder', 'INBOX');
        $this->migrator->add('inbound_mail.processed_folder', 'Folio-Traite');
        $this->migrator->add('inbound_mail.form_sources', []);
    }
};
