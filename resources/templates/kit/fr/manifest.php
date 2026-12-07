<?php

/**
 * French commercial kit, imported by `php artisan folio:templates:import`.
 * One entry: key, type, name, subject (e-mails only, or null) and file
 * (HTML + Twig syntax). A brochure carries `blocks` instead: a PHP file
 * that returns the list of its blocks. Every language folder has the same keys.
 */
return [
    // E-mails
    ['key' => 'prospection-premier-contact', 'type' => 'email', 'name' => 'Prospection : premier contact', 'subject' => '[Entreprise] — [sujet précis lié à votre métier]', 'file' => 'prospection-premier-contact.twig'],
    ['key' => 'prospection-relance-j5', 'type' => 'email', 'name' => 'Prospection : relance à J+5', 'subject' => 'Re : [objet initial]', 'file' => 'prospection-relance-j5.twig'],
    ['key' => 'prospection-relance-j12', 'type' => 'email', 'name' => 'Prospection : relance finale à J+12', 'subject' => 'Je clôture de mon côté', 'file' => 'prospection-relance-j12.twig'],
    ['key' => 'recommandation', 'type' => 'email', 'name' => 'Demande de recommandation', 'subject' => null, 'file' => 'recommandation.twig'],
    ['key' => 'rdv-confirmation', 'type' => 'email', 'name' => 'Confirmation du rendez-vous de découverte', 'subject' => 'Notre échange du [date] — ordre du jour', 'file' => 'rdv-confirmation.twig'],
    ['key' => 'rdv-compte-rendu', 'type' => 'email', 'name' => 'Compte rendu du rendez-vous', 'subject' => 'Compte rendu de notre échange du {{ rdv.date }}', 'file' => 'rdv-compte-rendu.twig'],
    ['key' => 'proposition-envoi', 'type' => 'email', 'name' => 'Envoi de la proposition', 'subject' => 'Proposition — [titre de la mission]', 'file' => 'proposition-envoi.twig'],
    ['key' => 'proposition-relance-j7', 'type' => 'email', 'name' => 'Proposition : relance à J+7', 'subject' => null, 'file' => 'proposition-relance-j7.twig'],
    ['key' => 'avancement-hebdo', 'type' => 'email', 'name' => 'Point d\'avancement hebdomadaire', 'subject' => '{{ entreprise.raison_sociale }} — avancement semaine du {{ avancement.semaine }}', 'file' => 'avancement-hebdo.twig'],
    ['key' => 'temoignage', 'type' => 'email', 'name' => 'Demande de témoignage', 'subject' => null, 'file' => 'temoignage.twig'],
    ['key' => 'relance-1-j1', 'type' => 'email', 'name' => 'Relance de facture n° 1 (J+1)', 'subject' => 'Facture {{ facture.numero }} — échéance du {{ facture.echeance }}', 'file' => 'relance-1-j1.twig'],
    ['key' => 'relance-2-j15', 'type' => 'email', 'name' => 'Relance de facture n° 2 (J+15)', 'subject' => '2e relance — facture {{ facture.numero }}', 'file' => 'relance-2-j15.twig'],
    ['key' => 'envoi-devis', 'type' => 'email', 'name' => 'Envoi d\'un devis ou d\'une proforma', 'subject' => 'Proposition — {{ devis.objet }}', 'file' => 'envoi-devis.twig'],

    // Documents
    ['key' => 'cgp', 'type' => 'document', 'name' => 'Conditions générales de prestation (exemple à adapter)', 'subject' => null, 'file' => 'cgp.twig'],
    ['key' => 'pv-reception', 'type' => 'document', 'name' => 'Procès-verbal de réception', 'subject' => null, 'file' => 'pv-reception.twig'],
    ['key' => 'mise-en-demeure', 'type' => 'document', 'name' => 'Mise en demeure de payer', 'subject' => null, 'file' => 'mise-en-demeure.twig'],
    ['key' => 'rapport-intervention', 'type' => 'document', 'name' => 'Rapport d\'intervention', 'subject' => null, 'file' => 'rapport-intervention.twig'],
    ['key' => 'note-livraison', 'type' => 'document', 'name' => 'Note de livraison', 'subject' => null, 'file' => 'note-livraison.twig'],
    ['key' => 'releve-temps', 'type' => 'document', 'name' => 'Relevé de temps mensuel', 'subject' => null, 'file' => 'releve-temps.twig'],
    ['key' => 'fiche-lancement', 'type' => 'document', 'name' => 'Fiche de lancement', 'subject' => null, 'file' => 'fiche-lancement.twig'],
    ['key' => 'cloture-mission', 'type' => 'document', 'name' => 'Clôture de mission', 'subject' => null, 'file' => 'cloture-mission.twig'],
    // Brochure: a list of blocks (PHP file) instead of an HTML body.
    ['key' => 'proposition-commerciale', 'type' => 'brochure', 'name' => 'Proposition commerciale', 'subject' => null, 'file' => null, 'blocks' => 'proposition-commerciale.blocks.php'],
];
