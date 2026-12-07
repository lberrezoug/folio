<?php

return [
    'model' => [
        'singular' => 'facture',
        'plural' => 'factures',
    ],
    'table' => [
        'empty_heading' => 'Aucune facture',
        'empty_description' => 'Créez votre première facture : elle sera numérotée à l\'émission.',
    ],
    'fields' => [
        'type' => 'Type',
        'due_on' => 'Échéance',
        'remaining' => 'Restant dû',
        'invoice_type' => 'Type de facture',
        'quote_reference' => 'Réf. devis',
        'payment_term_days' => 'Délai de paiement',
        'payment_term_helper' => 'L\'échéance est fixée à l\'émission (à réception pour un acompte).',
        'extra_payment_terms' => 'Mentions de règlement complémentaires',
        'lines_total' => 'Total des lignes',
        'lines_total_helper' => 'Sur une facture de solde, les déductions d\'acompte s\'ajoutent et sont recalculées à l\'émission.',
    ],
    'infolist' => [
        'invoice' => 'Facture',
        'amounts' => 'Montants',
        'net_payable' => 'Net à payer',
        'collected' => 'Encaissé',
        'credit_notes' => 'Avoirs',
    ],
    'actions' => [
        'issue' => [
            'label' => 'Émettre',
            'description' => 'Le numéro FAC- est attribué définitivement et l\'échéance est fixée. La facture ne pourra plus être modifiée ni supprimée.',
            'issued' => 'Facture :number émise',
        ],
        'record_payment' => [
            'label' => 'Enregistrer un paiement',
            'submit' => 'Enregistrer',
            'paid_on' => 'Date de paiement',
            'amount' => 'Montant',
            'method' => 'Mode',
            'reference' => 'Référence',
            'reference_helper' => 'Libellé du virement, numéro du chèque…',
            'attachment' => 'Pièce jointe',
            'attachment_helper' => 'Avis de virement ou chèque scanné : PDF, PNG ou JPG, 10 Mo au plus.',
            'recorded' => 'Paiement enregistré sur la facture :number',
        ],
        'issue_credit_note' => [
            'label' => 'Émettre un avoir',
            'description' => 'L\'avoir reçoit un numéro AV- définitif. Son montant ne peut pas dépasser le restant dû.',
            'submit' => 'Émettre l\'avoir',
            'amount' => 'Montant de l\'avoir',
            'reason' => 'Motif',
            'issued' => 'Avoir :number émis',
        ],
    ],
    'credit_notes' => [
        'title' => 'Avoirs',
        'model' => 'avoir',
        'empty_heading' => 'Aucun avoir',
        'number' => 'Numéro',
        'date' => 'Date',
        'amount' => 'Montant',
        'reason' => 'Motif',
    ],
    'payments' => [
        'title' => 'Paiements',
        'model' => 'paiement',
        'empty_heading' => 'Aucun paiement',
    ],
];
