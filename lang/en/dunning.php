<?php

return [
    'model' => [
        'singular' => 'reminder',
        'plural' => 'reminders to approve',
    ],
    'empty_heading' => 'No reminders to approve',
    'fields' => [
        'status' => 'Status',
        'invoice' => 'Invoice',
        'client' => 'Client',
        'step' => 'Step',
        'step_value' => 'D+:days',
        'channel' => 'Channel',
        'created_on' => 'Created on',
    ],
    'actions' => [
        'send' => [
            'label' => 'Review and send',
            'to' => 'Recipient',
            'subject' => 'Subject',
            'body' => 'Message',
            'submit' => 'Send',
            'sent' => 'Reminder sent',
        ],
        'download_letter' => 'Letter PDF',
        'posted' => [
            'label' => 'Mark as posted',
            'done' => 'Formal notice marked as posted',
        ],
        'dismiss' => [
            'label' => 'Dismiss',
            'done' => 'Reminder dismissed',
        ],
    ],
];
