<?php

return [
    'model' => [
        'singular' => 'relance',
        'plural' => 'relances à valider',
    ],
    'empty_heading' => 'Aucune relance à valider',
    'fields' => [
        'status' => 'Statut',
        'invoice' => 'Facture',
        'client' => 'Client',
        'step' => 'Palier',
        'step_value' => 'J+:days',
        'channel' => 'Canal',
        'created_on' => 'Créée le',
    ],
    'actions' => [
        'send' => [
            'label' => 'Relire et envoyer',
            'to' => 'Destinataire',
            'subject' => 'Objet',
            'body' => 'Message',
            'submit' => 'Envoyer',
            'sent' => 'Relance envoyée',
        ],
        'download_letter' => 'Lettre PDF',
        'posted' => [
            'label' => 'Marquer comme postée',
            'done' => 'Mise en demeure marquée comme postée',
        ],
        'dismiss' => [
            'label' => 'Écarter',
            'done' => 'Relance écartée',
        ],
    ],
];
