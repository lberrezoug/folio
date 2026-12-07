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

    /*
    | Read-only API (/api/v1), turned on in the settings. The seal file lists the tokens that may
    | still be used. It is outside the database and outside the backed up folders, so that no
    | restore can bring a revoked token back.
    */
    'api' => [
        'seal_path' => storage_path('app/api/token-seals.json'),
        'rate_per_minute' => 60,
        'failures_per_minute' => 10,
    ],

];
