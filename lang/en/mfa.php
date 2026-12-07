<?php

return [
    'email' => [
        'subject' => 'Folio: your sign-in code',
        'intro' => 'Use this code to finish signing in to Folio.',
        'code' => 'Your code: :code',
        'expires' => 'This code is valid for :minutes minute.|This code is valid for :minutes minutes.',
        'not_you' => 'If you did not try to sign in, ignore this e-mail and change your password.',
        'mail_not_configured' => 'The e-mail code cannot be turned on yet: Folio cannot send e-mail until the mail server is set up (Settings, E-mail).',
        'owner_warning' => 'E-mail codes are weaker than an authenticator app: whoever reads your mailbox can sign in once they know your password. Keep the app as your main method.',
    ],
];
