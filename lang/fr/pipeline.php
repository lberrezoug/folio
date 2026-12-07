<?php

return [
    'stages' => [
        'model_label' => 'étape du pipeline',
        'plural_model_label' => 'étapes du pipeline',
        'navigation_label' => 'Étapes du pipeline',
        'fields' => [
            'name' => 'Libellé',
            'color' => 'Couleur',
            'is_won' => 'Étape gagnée',
            'is_lost' => 'Étape perdue',
        ],
        'helpers' => [
            'is_won' => 'L\'affaire compte comme signée.',
            'is_lost' => 'L\'opportunité sort des actions du jour.',
        ],
        'columns' => [
            'order' => 'Ordre',
            'won' => 'Gagnée',
            'lost' => 'Perdue',
        ],
    ],
    'title' => 'Pipeline',
    'card' => [
        'singular' => 'opportunité',
        'plural' => 'opportunités',
    ],
    'actions' => [
        'edit' => 'Modifier',
    ],
];
