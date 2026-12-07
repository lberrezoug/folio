<?php

return [
    'title' => 'Opportunities',
    'model_label' => 'opportunity',
    'plural_model_label' => 'opportunities',
    'sections' => [
        'opportunity' => 'Opportunity',
        'next_action' => 'Next action',
    ],
    'fields' => [
        'title' => 'Title',
        'company' => 'Company',
        'contact' => 'Contact',
        'stage' => 'Stage',
        'estimated_amount' => 'Estimated amount',
        'probability' => 'Probability',
        'next_action' => 'Action',
        'next_action_date' => 'Date',
    ],
    'table' => [
        'empty_heading' => 'No opportunities',
        'empty_description' => 'An opportunity tracks a deal from first contact to signature.',
        'probability' => 'Prob.',
        'next_action' => 'Next action',
        'next_action_date' => 'On',
    ],
    'actions' => [
        'create_quote' => 'Create a quote',
    ],
];
