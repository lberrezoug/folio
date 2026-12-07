<?php

return [
    'email' => [
        'subject' => 'Folio : votre code de connexion',
        'intro' => 'Utilisez ce code pour terminer votre connexion à Folio.',
        'code' => 'Votre code : :code',
        'expires' => 'Ce code est valable :minutes minute.|Ce code est valable :minutes minutes.',
        'not_you' => 'Si vous n\'avez pas essayé de vous connecter, ignorez cet e-mail et changez votre mot de passe.',
        'mail_not_configured' => 'Le code par e-mail ne peut pas encore être activé : Folio ne peut pas envoyer d\'e-mail tant que le serveur de messagerie n\'est pas configuré (Paramètres, E-mail).',
        'owner_warning' => 'Un code par e-mail est moins sûr qu\'une application d\'authentification : quiconque lit votre boîte mail peut se connecter s\'il connaît votre mot de passe. Gardez l\'application comme méthode principale.',
    ],
];
