<?php

return [
    'title' => 'Contacts',
    'model_label' => 'contact',
    'plural_model_label' => 'contacts',
    'sections' => [
        'identity' => 'Identité',
        'contact_details' => 'Coordonnées et rôles',
    ],
    'fields' => [
        'locale' => 'Langue des documents et e-mails',
        'locale_company' => 'Celle de l\'entreprise',
        'company' => 'Entreprise',
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'job_title' => 'Fonction',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'is_signatory' => 'Signataire habilité',
        'is_billing_contact' => 'Contact facturation',
    ],
    'helpers' => [
        'locale' => 'Devis, factures, contrats, documents de mission et leurs e-mails partent dans cette langue.',
        'encrypted' => 'Chiffré en base.',
    ],
    'table' => [
        'empty_heading' => 'Aucun contact',
        'empty_description' => 'Les contacts apparaissent ici une fois rattachés à une entreprise.',
        'is_signatory' => 'Signataire',
        'is_billing_contact' => 'Facturation',
        'retention' => 'Conservation',
    ],
    'retention' => [
        'anonymized' => 'Anonymisé',
        'to_anonymize' => 'À anonymiser',
        'flagged_tooltip' => 'Prospect sans échange depuis la durée de conservation (signalé le :date)',
    ],
    'compliance' => [
        'export_json' => 'Exporter ses données (JSON)',
        'export_pdf' => 'Exporter ses données (PDF)',
        'group' => 'Données personnelles',
        'anonymize' => 'Anonymiser',
        'anonymize_heading' => 'Anonymiser ce contact',
        'anonymize_description' => 'Nom, fonction, e-mail, téléphone et comptes rendus d\'échanges sont effacés, y compris dans le journal d\'activité. Les factures, avoirs et paiements restent intacts (conservation 10 ans). Cette opération est définitive.',
        'anonymize_submit' => 'Anonymiser définitivement',
        'anonymize_failed' => 'Anonymisation impossible',
        'anonymized' => 'Contact anonymisé',
        'download' => 'Télécharger',
    ],
];
