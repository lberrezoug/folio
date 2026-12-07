<?php

/**
 * Commercial proposal of the kit, as blocks (French).
 * Bracketed passages are to be completed in the draft; finalization
 * is blocked as long as any remain.
 */
return [
    ['type' => 'cover', 'data' => [
        'style' => 'theme',
        'kicker' => 'Proposition commerciale',
        'title' => '[Titre orienté résultat, ex. « Réussir le projet [objet] de {{ entreprise.raison_sociale }} »]',
        'client_line' => 'Pour {{ entreprise.raison_sociale }}, à l\'attention de {{ contact.prenom }} {{ contact.nom }}{% if contact.fonction %}, {{ contact.fonction }}{% endif %}',
        'reference_line' => 'Réf. {{ devis.numero }} · {{ devis.date }} · Valable 30 jours',
    ]],
    ['type' => 'text', 'data' => [
        'heading' => 'Votre situation',
        'body' => '<p>[3 à 5 lignes reprenant le compte rendu de découverte, avec les mots du client.]</p>',
    ]],
    ['type' => 'key-figures', 'data' => ['items' => [
        ['value' => '[chiffre]', 'label' => '[ce qu\'il mesure]'],
        ['value' => '[chiffre]', 'label' => '[ce qu\'il mesure]'],
        ['value' => '[chiffre]', 'label' => '[ce qu\'il mesure]'],
    ]]],
    ['type' => 'callout', 'data' => [
        'title' => 'Les enjeux',
        'body' => '<ul><li>[Conséquence 1 si rien ne change : retard, coût, temps perdu, image]</li><li>[Conséquence 2]</li><li>[Objectif visé et échéance]</li></ul>',
    ]],
    ['type' => 'phases', 'data' => [
        'heading' => 'Ce que je propose',
        'intro' => 'Chaque phase se termine par un livrable que vous pouvez vérifier.',
        'new_page' => true,
        'rows' => [
            ['name' => 'Cadrage', 'content' => '[échanges, recueil des besoins, état des lieux]', 'deliverable' => '[Note de cadrage]', 'duration' => '[x] jours'],
            ['name' => 'Réalisation', 'content' => '[travaux prévus]', 'deliverable' => '[Livrable principal]', 'duration' => '[x] jours'],
            ['name' => 'Livraison et suivi (option)', 'content' => '[remise, ajustements, accompagnement]', 'deliverable' => 'Note de livraison', 'duration' => '[x] jours'],
        ],
    ]],
    ['type' => 'text', 'data' => [
        'heading' => 'Périmètre',
        'body' => '<ul><li><strong>Inclus :</strong> [liste précise]</li><li><strong>Non inclus :</strong> achats de fournitures ou de matériel, interventions hors périmètre, [autre]</li><li><strong>Hypothèses :</strong> accès aux informations et aux lieux nécessaires, un interlocuteur désigné, réponses sous 3 jours ouvrés</li></ul>',
    ]],
    ['type' => 'milestones', 'data' => [
        'heading' => 'Planning',
        'items' => [
            ['when' => '[date]', 'what' => 'Démarrage, après réception de l\'acompte'],
            ['when' => '[date]', 'what' => '[jalon intermédiaire]'],
            ['when' => '[date]', 'what' => 'Livraison finale'],
        ],
    ]],
    ['type' => 'about', 'data' => [
        'heading' => 'Pourquoi moi',
        'new_page' => true,
        'body' => '<p>{{ parametres.prenom }} {{ parametres.nom }} — {{ parametres.activite }}. [Deux ou trois phrases : parcours, type de clients, façon de travailler.]</p>',
        'points' => [
            ['title' => 'Savoir-faire', 'text' => '[vos domaines de compétence]'],
            ['title' => 'Référence', 'text' => '[une référence ou un résultat chiffré]'],
            ['title' => 'Un interlocuteur unique', 'text' => 'Du premier échange à la livraison'],
        ],
    ]],
    ['type' => 'pricing', 'data' => [
        'heading' => 'Investissement',
        'intro' => 'Le détail ci-dessous reprend le devis {{ devis.numero }}, joint à cette proposition.',
        'note' => '',
    ]],
    ['type' => 'milestones', 'data' => [
        'heading' => 'Prochaines étapes',
        'items' => [
            ['when' => '1', 'what' => 'Retour du devis signé avec la mention « Bon pour accord »'],
            ['when' => '2', 'what' => 'Règlement de l\'acompte de [40] %'],
            ['when' => '3', 'what' => 'Réunion de lancement le [date]'],
        ],
    ]],
    ['type' => 'signatures', 'data' => [
        'client_label' => 'Nom, date, signature et cachet, précédés de « Bon pour accord »',
        'provider_label' => '',
    ]],
];
