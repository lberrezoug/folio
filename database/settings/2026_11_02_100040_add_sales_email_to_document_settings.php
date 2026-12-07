<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // "Proposal sending e-mail" of the sales kit.
        $this->migrator->add('documents.sales_email_subject', 'Proposition — {{ document.objet }}');
        $this->migrator->add('documents.sales_email_body', implode("\n", [
            'Bonjour {{ contact.prenom }},',
            '',
            'Comme convenu, vous trouverez ci-joint {{ document.libelle }} pour {{ document.objet }}, d\'un montant de {{ document.total }}.',
            '',
            'L\'offre est valable jusqu\'au {{ document.date_validite }}. Je vous propose de la parcourir ensemble à votre convenance.',
            '',
            'Cordialement,',
            '{{ emetteur.prenom }} {{ emetteur.nom }}',
        ]));
    }
};
