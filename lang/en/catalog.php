<?php

return [
    'service' => [
        'singular' => 'service',
        'plural' => 'services',
        'navigation' => 'Catalog',
    ],
    'fields' => [
        'name' => 'Name',
        'description' => 'Description',
        'unit' => 'Unit',
        'unit_price' => 'Unit price',
        'is_active' => 'Active',
        'is_active_helper' => 'An inactive service is no longer offered on quotes.',
    ],
    'translations' => [
        'section' => 'Other languages',
        'help' => 'Name and description used on the quotes of clients who use this language. Empty: the name above.',
        'name' => 'Name (:language)',
        'description' => 'Description (:language)',
    ],
];
