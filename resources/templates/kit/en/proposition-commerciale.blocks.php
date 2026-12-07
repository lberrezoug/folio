<?php

/**
 * Commercial proposal of the kit, as blocks (English).
 * Bracketed passages are to be completed in the draft; finalization
 * is blocked as long as any remain.
 */
return [
    ['type' => 'cover', 'data' => [
        'style' => 'theme',
        'kicker' => 'Commercial proposal',
        'title' => '[Result-oriented title, e.g. "Delivering the [subject] project of {{ entreprise.raison_sociale }}"]',
        'client_line' => 'For {{ entreprise.raison_sociale }}, for the attention of {{ contact.prenom }} {{ contact.nom }}{% if contact.fonction %}, {{ contact.fonction }}{% endif %}',
        'reference_line' => 'Ref. {{ devis.numero }} · {{ devis.date }} · Valid for 30 days',
    ]],
    ['type' => 'text', 'data' => [
        'heading' => 'Your situation',
        'body' => '<p>[3 to 5 lines from the discovery meeting notes, in the client\'s own words.]</p>',
    ]],
    ['type' => 'key-figures', 'data' => ['items' => [
        ['value' => '[figure]', 'label' => '[what it measures]'],
        ['value' => '[figure]', 'label' => '[what it measures]'],
        ['value' => '[figure]', 'label' => '[what it measures]'],
    ]]],
    ['type' => 'callout', 'data' => [
        'title' => 'What is at stake',
        'body' => '<ul><li>[Consequence 1 if nothing changes: delay, cost, lost time, image]</li><li>[Consequence 2]</li><li>[Target goal and deadline]</li></ul>',
    ]],
    ['type' => 'phases', 'data' => [
        'heading' => 'What I propose',
        'intro' => 'Each phase ends with a deliverable you can check.',
        'new_page' => true,
        'rows' => [
            ['name' => 'Scoping', 'content' => '[meetings, needs gathering, current situation]', 'deliverable' => '[Scoping note]', 'duration' => '[x] days'],
            ['name' => 'Delivery', 'content' => '[planned work]', 'deliverable' => '[Main deliverable]', 'duration' => '[x] days'],
            ['name' => 'Handover and follow-up (option)', 'content' => '[handover, adjustments, support]', 'deliverable' => 'Delivery note', 'duration' => '[x] days'],
        ],
    ]],
    ['type' => 'text', 'data' => [
        'heading' => 'Scope',
        'body' => '<ul><li><strong>Included:</strong> [precise list]</li><li><strong>Not included:</strong> purchase of supplies or equipment, out-of-scope work, [other]</li><li><strong>Assumptions:</strong> access to the information and places needed, a designated contact, answers within 3 working days</li></ul>',
    ]],
    ['type' => 'milestones', 'data' => [
        'heading' => 'Schedule',
        'items' => [
            ['when' => '[date]', 'what' => 'Start, once the deposit is received'],
            ['when' => '[date]', 'what' => '[intermediate milestone]'],
            ['when' => '[date]', 'what' => 'Final delivery'],
        ],
    ]],
    ['type' => 'about', 'data' => [
        'heading' => 'Why me',
        'new_page' => true,
        'body' => '<p>{{ parametres.prenom }} {{ parametres.nom }} — {{ parametres.activite }}. [Two or three sentences: background, type of clients, way of working.]</p>',
        'points' => [
            ['title' => 'Expertise', 'text' => '[your areas of expertise]'],
            ['title' => 'Reference', 'text' => '[a reference or a measurable result]'],
            ['title' => 'A single point of contact', 'text' => 'From the first meeting to delivery'],
        ],
    ]],
    ['type' => 'pricing', 'data' => [
        'heading' => 'Investment',
        'intro' => 'The details below are taken from quote {{ devis.numero }}, attached to this proposal.',
        'note' => '',
    ]],
    ['type' => 'milestones', 'data' => [
        'heading' => 'Next steps',
        'items' => [
            ['when' => '1', 'what' => 'Return of the quote signed with the words "Approved"'],
            ['when' => '2', 'what' => 'Payment of the [40] % deposit'],
            ['when' => '3', 'what' => 'Kick-off meeting on [date]'],
        ],
    ]],
    ['type' => 'signatures', 'data' => [
        'client_label' => 'Name, date, signature and stamp, preceded by "Approved"',
        'provider_label' => '',
    ]],
];
