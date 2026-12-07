<?php

return [
    'stages' => [
        'model_label' => 'pipeline stage',
        'plural_model_label' => 'pipeline stages',
        'navigation_label' => 'Pipeline stages',
        'fields' => [
            'name' => 'Label',
            'color' => 'Color',
            'is_won' => 'Won stage',
            'is_lost' => 'Lost stage',
        ],
        'helpers' => [
            'is_won' => 'The deal counts as signed.',
            'is_lost' => 'The opportunity no longer appears in today\'s actions.',
        ],
        'columns' => [
            'order' => 'Order',
            'won' => 'Won',
            'lost' => 'Lost',
        ],
    ],
    'title' => 'Pipeline',
    'card' => [
        'singular' => 'opportunity',
        'plural' => 'opportunities',
    ],
    'actions' => [
        'edit' => 'Edit',
    ],
];
