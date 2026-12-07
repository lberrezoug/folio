<?php

return [

    /*
    | Strict-Transport-Security, sent on HTTPS requests only.
    | Can be turned off while the certificate is being set up.
    */

    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', true),
        'max_age' => 31536000,
    ],

];
