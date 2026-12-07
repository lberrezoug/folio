<?php

// "Generate from my activities" action (Templates, Contracts and Missions pages).

return [
    'label' => 'Générer depuis mes activités',
    'heading' => 'Générer les modèles depuis mes activités',
    'submit' => 'Générer',
    'activities' => 'Activités déclarées dans Identité : :activities.',
    'no_activity' => 'Aucune activité déclarée',
    'no_activity_help' => 'Déclarez votre activité principale dans Paramètres > Identité. En attendant, seul le socle commun, valable pour toutes les activités, est proposé.',
    'locales' => 'Langues',
    'locales_help' => 'Par défaut : la langue des documents et celles choisies pour vos clients.',
    'summary' => 'Modèles à créer : :missing · déjà à jour : :same · différents de la version de Folio : :different.',
    'replace' => 'Remplacer par la version de Folio',
    'replace_help' => 'Seuls les modèles cochés sont remplacés. L\'ancienne version reste dans l\'historique du modèle et peut être restaurée.',
    'checklists' => 'Remplacer aussi les listes de tâches types des missions',
    'checklists_help' => 'Lancement : :launch. La clôture est remplacée de la même façon.',
    'done' => 'Modèles générés : :created créé(s), :replaced remplacé(s).',
    'services' => [
        'heading' => 'Prestations types de mes activités',
        'list' => 'Prestations à ajouter au catalogue',
        'help' => 'Elles sont créées sans prix et désactivées : saisissez leur prix, puis activez-les.',
        'none' => 'Aucune prestation type à proposer : déclarez vos activités dans Paramètres > Identité, ou elles sont déjà dans votre catalogue.',
        'done' => 'Prestations ajoutées au catalogue : :count. Saisissez leur prix puis activez-les.',
    ],
];
