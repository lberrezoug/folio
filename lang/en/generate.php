<?php

// "Generate from my activities" action (Templates, Contracts and Missions pages).

return [
    'label' => 'Generate from my activities',
    'heading' => 'Generate templates from my activities',
    'submit' => 'Generate',
    'activities' => 'Activities declared in Identity: :activities.',
    'no_activity' => 'No activity declared',
    'no_activity_help' => 'Declare your main activity in Settings > Identity. Until then, only the common base, valid for every activity, is offered.',
    'locales' => 'Languages',
    'locales_help' => 'By default: the documents language and the languages chosen for your clients.',
    'summary' => 'Templates to create: :missing · already up to date: :same · different from Folio\'s version: :different.',
    'replace' => 'Replace with Folio\'s version',
    'replace_help' => 'Only the ticked templates are replaced. The previous version stays in the template history and can be restored.',
    'checklists' => 'Also replace the mission checklists',
    'checklists_help' => 'Launch: :launch. Closing is replaced the same way.',
    'done' => 'Templates generated: :created created, :replaced replaced.',
    'services' => [
        'heading' => 'Typical services of my activities',
        'list' => 'Services to add to the catalogue',
        'help' => 'They are created without a price and inactive: set their price, then activate them.',
        'none' => 'No typical service to suggest: declare your activities in Settings > Identity, or they are already in your catalogue.',
        'done' => 'Services added to the catalogue: :count. Set their price, then activate them.',
    ],
];
