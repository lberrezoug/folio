<?php

return [
    'draft_number' => 'draft',
    'states' => [
        'draft' => 'a draft',
        'issued_m' => 'issued',
        'issued_f' => 'issued',
        'finalized' => 'finalized',
        'sent_quote' => 'a sent quote',
        'accepted_quote' => 'an accepted quote',
        'unchanged_during_finalization' => 'unchanged during finalization',
        'in_draft' => 'in draft',
        'draft_or_sent' => 'a draft or a sent document',
    ],
    'dates' => [
        'lift' => 'lifting',
        'signature' => 'signature',
        'validation' => 'validation',
    ],
    'subjects' => [
        'contact' => 'The contact',
        'contract' => 'The contract',
        'quote' => 'The quote',
        'parent_contract' => 'The parent contract',
        'credit_note' => 'The credit note',
        'credit_note_amount' => 'The credit note amount',
        'payment' => 'The payment',
        'payment_amount' => 'The payment amount',
        'signed_report' => 'The signed acceptance report',
        'signed_scan' => 'The signed scan',
        'issued_sheet' => 'The issued sheet',
        'time_sheet_of' => 'The :month time sheet',
    ],
];
