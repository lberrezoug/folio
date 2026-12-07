<?php

/*
 * Project information shown on the About page. These are facts about the software itself:
 * they are not the identity of the business that uses it (Settings > Identity).
 */
return [
    // Set by the Docker image (FOLIO_VERSION build argument); "dev" outside a release image.
    'version' => env('FOLIO_VERSION', 'dev'),

    'repository' => 'https://github.com/lberrezoug/folio',

    'license' => 'MIT',

    'author' => [
        'name' => 'Mohamed Lotfi Berrezoug',
        'website' => 'https://berrezoug-itconsulting.dz/',
    ],
];
