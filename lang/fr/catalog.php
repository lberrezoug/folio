<?php

return [
    'service' => [
        'singular' => 'prestation',
        'plural' => 'prestations',
        'navigation' => 'Catalogue',
    ],
    'fields' => [
        'name' => 'Libellé',
        'description' => 'Description',
        'unit' => 'Unité',
        'unit_price' => 'Prix unitaire',
        'is_active' => 'Active',
        'is_active_helper' => 'Une prestation inactive n\'est plus proposée sur les devis.',
    ],
    'translations' => [
        'section' => 'Autres langues',
        'help' => 'Nom et description repris sur les devis des clients qui utilisent cette langue. Vide : le texte ci-dessus.',
        'name' => 'Nom (:language)',
        'description' => 'Description (:language)',
    ],
];
