<?php

/**
 * English commercial kit, imported by `php artisan folio:templates:import`.
 * One entry: key, type, name, subject (e-mails only, or null) and file
 * (HTML + Twig syntax). A brochure carries `blocks` instead: a PHP file
 * that returns the list of its blocks. Every language folder has the same keys.
 */
return [
    // E-mails
    ['key' => 'prospection-premier-contact', 'type' => 'email', 'name' => 'Prospecting: first contact', 'subject' => '[Company] — [precise topic related to your trade]', 'file' => 'prospection-premier-contact.twig'],
    ['key' => 'prospection-relance-j5', 'type' => 'email', 'name' => 'Prospecting: follow-up on day 5', 'subject' => 'Re: [initial subject]', 'file' => 'prospection-relance-j5.twig'],
    ['key' => 'prospection-relance-j12', 'type' => 'email', 'name' => 'Prospecting: last follow-up on day 12', 'subject' => 'Closing the loop on my side', 'file' => 'prospection-relance-j12.twig'],
    ['key' => 'recommandation', 'type' => 'email', 'name' => 'Asking for a referral', 'subject' => null, 'file' => 'recommandation.twig'],
    ['key' => 'rdv-confirmation', 'type' => 'email', 'name' => 'Confirming the discovery meeting', 'subject' => 'Our meeting on [date] — agenda', 'file' => 'rdv-confirmation.twig'],
    ['key' => 'rdv-compte-rendu', 'type' => 'email', 'name' => 'Meeting notes', 'subject' => 'Notes from our meeting on {{ rdv.date }}', 'file' => 'rdv-compte-rendu.twig'],
    ['key' => 'proposition-envoi', 'type' => 'email', 'name' => 'Sending the proposal', 'subject' => 'Proposal — [title of the assignment]', 'file' => 'proposition-envoi.twig'],
    ['key' => 'proposition-relance-j7', 'type' => 'email', 'name' => 'Proposal: follow-up on day 7', 'subject' => null, 'file' => 'proposition-relance-j7.twig'],
    ['key' => 'avancement-hebdo', 'type' => 'email', 'name' => 'Weekly progress update', 'subject' => '{{ entreprise.raison_sociale }} — progress for the week of {{ avancement.semaine }}', 'file' => 'avancement-hebdo.twig'],
    ['key' => 'temoignage', 'type' => 'email', 'name' => 'Asking for a testimonial', 'subject' => null, 'file' => 'temoignage.twig'],
    ['key' => 'relance-1-j1', 'type' => 'email', 'name' => 'Invoice reminder no. 1 (day 1)', 'subject' => 'Invoice {{ facture.numero }} — due on {{ facture.echeance }}', 'file' => 'relance-1-j1.twig'],
    ['key' => 'relance-2-j15', 'type' => 'email', 'name' => 'Invoice reminder no. 2 (day 15)', 'subject' => '2nd reminder — invoice {{ facture.numero }}', 'file' => 'relance-2-j15.twig'],
    ['key' => 'envoi-devis', 'type' => 'email', 'name' => 'Sending a quote or a proforma', 'subject' => 'Proposal — {{ devis.objet }}', 'file' => 'envoi-devis.twig'],

    // Documents
    ['key' => 'cgp', 'type' => 'document', 'name' => 'General terms of service (example to adapt)', 'subject' => null, 'file' => 'cgp.twig'],
    ['key' => 'pv-reception', 'type' => 'document', 'name' => 'Acceptance report', 'subject' => null, 'file' => 'pv-reception.twig'],
    ['key' => 'mise-en-demeure', 'type' => 'document', 'name' => 'Formal notice to pay', 'subject' => null, 'file' => 'mise-en-demeure.twig'],
    ['key' => 'rapport-intervention', 'type' => 'document', 'name' => 'Intervention report', 'subject' => null, 'file' => 'rapport-intervention.twig'],
    ['key' => 'note-livraison', 'type' => 'document', 'name' => 'Delivery note', 'subject' => null, 'file' => 'note-livraison.twig'],
    ['key' => 'releve-temps', 'type' => 'document', 'name' => 'Monthly time sheet', 'subject' => null, 'file' => 'releve-temps.twig'],
    ['key' => 'fiche-lancement', 'type' => 'document', 'name' => 'Kick-off sheet', 'subject' => null, 'file' => 'fiche-lancement.twig'],
    ['key' => 'cloture-mission', 'type' => 'document', 'name' => 'Closing the assignment', 'subject' => null, 'file' => 'cloture-mission.twig'],
    // Brochure: a list of blocks (PHP file) instead of an HTML body.
    ['key' => 'proposition-commerciale', 'type' => 'brochure', 'name' => 'Commercial proposal', 'subject' => null, 'file' => null, 'blocks' => 'proposition-commerciale.blocks.php'],
];
