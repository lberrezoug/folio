<?php

return [
    'model_label' => 'entreprise',
    'plural_model_label' => 'entreprises',
    'sections' => [
        'identification' => 'Identification',
        'purchasing' => 'Circuit d\'achat et paiement',
        'notes' => 'Notes',
        'client_file' => 'Fiche client',
    ],
    'fields' => [
        'locale' => 'Langue des documents et e-mails',
        'locale_default' => 'Par défaut (:language)',
        'legal_name' => 'Raison sociale',
        'legal_form' => 'Forme juridique',
        'address' => 'Adresse du siège',
        'source' => 'Origine du contact',
        'purchase_order_required' => 'Bon de commande exigé',
        'proforma_required' => 'Proforma exigée',
        'purchasing_process' => 'Circuit d\'achat',
        'usual_payment_method' => 'Mode de paiement habituel',
        'observed_payment_days' => 'Délai de paiement constaté',
        'origin' => 'Origine',
        'observed_days_short' => 'Délai constaté',
        'payment_method' => 'Mode de paiement',
    ],
    'helpers' => [
        'locale' => 'Devis, factures, contrats, documents de mission et leurs e-mails partent dans cette langue.',
        'encrypted' => 'Chiffré en base.',
        'encrypted_plural' => 'Chiffrées en base.',
    ],
    'validation' => [
        'nif' => 'Le NIF compte 15 à 20 chiffres, sans espace.',
    ],
    'units' => [
        'days' => 'jours',
        'days_short' => 'j',
    ],
    'infolist' => [
        'no_notes' => 'Aucune note.',
    ],
    'table' => [
        'empty_heading' => 'Aucune entreprise',
        'empty_description' => 'Ajoutez votre premier client ou prospect pour commencer le suivi.',
        'legal_form' => 'Forme',
        'contacts' => 'Contacts',
        'proforma' => 'Proforma',
        'updated_at' => 'Modifiée le',
    ],
];
