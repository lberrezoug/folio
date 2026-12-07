<?php

return [
    'model' => [
        'singular' => 'receipt',
        'plural' => 'receipts',
    ],
    'fields' => [
        'paid_on' => 'Date',
        'invoice' => 'Invoice',
        'client' => 'Client',
        'method' => 'Method',
        'reference' => 'Reference',
        'amount' => 'Amount',
        'cancelled_at' => 'Cancelled on',
        'total' => 'Total',
    ],
    'filters' => [
        'paid_from' => 'Paid from',
        'paid_until' => 'to',
        'cancelled' => 'Cancelled payments',
        'all' => 'All',
        'cancelled_only' => 'Cancelled only',
        'not_cancelled' => 'Not cancelled',
    ],
    'actions' => [
        'attachment' => 'Attachment',
        'cancel' => [
            'label' => 'Cancel',
            'description' => 'The payment is kept as an accounting record but no longer counts in the receipts.',
            'submit' => 'Cancel the payment',
            'reason' => 'Reason',
            'cancelled' => 'Payment cancelled',
        ],
    ],
];
