<?php

return [
    'model' => [
        'singular' => 'encaissement',
        'plural' => 'encaissements',
    ],
    'fields' => [
        'paid_on' => 'Date',
        'invoice' => 'Facture',
        'client' => 'Client',
        'method' => 'Mode',
        'reference' => 'Référence',
        'amount' => 'Montant',
        'cancelled_at' => 'Annulé le',
        'total' => 'Total',
    ],
    'filters' => [
        'paid_from' => 'Payé du',
        'paid_until' => 'au',
        'cancelled' => 'Paiements annulés',
        'all' => 'Tous',
        'cancelled_only' => 'Annulés seulement',
        'not_cancelled' => 'Non annulés',
    ],
    'actions' => [
        'attachment' => 'Pièce jointe',
        'cancel' => [
            'label' => 'Annuler',
            'description' => 'Le paiement est conservé comme pièce comptable mais ne compte plus dans les encaissements.',
            'submit' => 'Annuler le paiement',
            'reason' => 'Motif',
            'cancelled' => 'Paiement annulé',
        ],
    ],
];
