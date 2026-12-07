<?php

return [
    'model' => [
        'singular' => 'invoice',
        'plural' => 'invoices',
    ],
    'table' => [
        'empty_heading' => 'No invoices',
        'empty_description' => 'Create your first invoice: it will be numbered when issued.',
    ],
    'fields' => [
        'type' => 'Type',
        'due_on' => 'Due date',
        'remaining' => 'Amount due',
        'invoice_type' => 'Invoice type',
        'quote_reference' => 'Quote ref.',
        'payment_term_days' => 'Payment term',
        'payment_term_helper' => 'The due date is set when the invoice is issued (on receipt for a deposit).',
        'extra_payment_terms' => 'Additional payment notes',
        'lines_total' => 'Lines total',
        'lines_total_helper' => 'On a balance invoice, deposit deductions are added and recalculated when issued.',
    ],
    'infolist' => [
        'invoice' => 'Invoice',
        'amounts' => 'Amounts',
        'net_payable' => 'Net payable',
        'collected' => 'Collected',
        'credit_notes' => 'Credit notes',
    ],
    'actions' => [
        'issue' => [
            'label' => 'Issue',
            'description' => 'The FAC- number is assigned permanently and the due date is set. The invoice can no longer be edited or deleted.',
            'issued' => 'Invoice :number issued',
        ],
        'record_payment' => [
            'label' => 'Record a payment',
            'submit' => 'Record',
            'paid_on' => 'Payment date',
            'amount' => 'Amount',
            'method' => 'Method',
            'reference' => 'Reference',
            'reference_helper' => 'Transfer description, cheque number…',
            'attachment' => 'Attachment',
            'attachment_helper' => 'Transfer advice or scanned cheque: PDF, PNG or JPG, 10 MB at most.',
            'recorded' => 'Payment recorded on invoice :number',
        ],
        'issue_credit_note' => [
            'label' => 'Issue a credit note',
            'description' => 'The credit note gets a permanent AV- number. Its amount cannot exceed the amount due.',
            'submit' => 'Issue the credit note',
            'amount' => 'Credit note amount',
            'reason' => 'Reason',
            'issued' => 'Credit note :number issued',
        ],
    ],
    'credit_notes' => [
        'title' => 'Credit notes',
        'model' => 'credit note',
        'empty_heading' => 'No credit notes',
        'number' => 'Number',
        'date' => 'Date',
        'amount' => 'Amount',
        'reason' => 'Reason',
    ],
    'payments' => [
        'title' => 'Payments',
        'model' => 'payment',
        'empty_heading' => 'No payments',
    ],
];
