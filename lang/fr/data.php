<?php

return [
    'navigation' => 'Démonstration et remise à zéro',
    'title' => 'Démonstration et remise à zéro',
    'demo' => [
        'heading' => 'Données de démonstration',
        'help' => 'Une agence événementielle fictive, dans la langue de votre interface : entreprises, contacts, prestations, opportunités, devis, factures, paiements, un avoir, une mission et une proposition. Aucun compte n\'est créé et aucun paramètre ne change : les documents portent votre identité telle qu\'elle est. Ils prennent de vrais numéros, que la remise à zéro fait repartir à 1.',
        'not_empty' => 'Les données de démonstration ne se chargent que dans une base vide.',
        'action' => 'Charger les données de démonstration',
        'modal_description' => 'Des fiches fictives sont ajoutées à votre base vide. La remise à zéro les enlève ensuite.',
        'done' => 'Données de démonstration chargées',
    ],
    'reset' => [
        'heading' => 'Remise à zéro',
        'erased' => 'Effacés : entreprises, contacts, échanges, demandes, opportunités, devis, factures, avoirs, paiements, contrats, documents, missions, leurs fichiers, et la numérotation, qui repart à 1.',
        'kept' => 'Conservés : comptes, paramètres, modèles, étapes du pipeline, registre des traitements, journal d\'activité et sauvegardes.',
        'retention' => 'Les pièces comptables se conservent 10 ans. N\'effacez jamais de vraies factures sans une copie que vous gardez.',
        'action' => 'Remettre les données à zéro',
        'modal_description' => 'Une sauvegarde est faite avant ; rien n\'est effacé si elle échoue. Folio est indisponible pendant l\'opération. La restauration de cette sauvegarde rétablit tout.',
        'catalogue' => 'Effacer aussi le catalogue de prestations',
        'acknowledge' => 'Je sais que les pièces comptables se conservent 10 ans',
        'type_word' => 'Saisissez :word pour confirmer',
        'word' => 'EFFACER',
        'queued' => 'Remise à zéro demandée',
        'safety_failed' => 'La sauvegarde de l\'état actuel a échoué : rien n\'a été effacé.',
        'interrupted' => 'La remise à zéro a été interrompue. Vérifiez les données, puis recommencez.',
        'state' => [
            'pending' => 'Une remise à zéro est en attente ou en cours. Elle démarre en moins d\'une minute.',
            'done' => 'Les données ont été remises à zéro.',
            'failed' => 'La remise à zéro a échoué.',
        ],
    ],
];
