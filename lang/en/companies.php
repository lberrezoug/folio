<?php

return [
    'model_label' => 'company',
    'plural_model_label' => 'companies',
    'sections' => [
        'identification' => 'Identification',
        'purchasing' => 'Purchasing and payment',
        'notes' => 'Notes',
        'client_file' => 'Client file',
    ],
    'fields' => [
        'locale' => 'Language of documents and e-mails',
        'locale_default' => 'Default (:language)',
        'legal_name' => 'Company name',
        'legal_form' => 'Legal form',
        'address' => 'Head office address',
        'source' => 'Contact source',
        'purchase_order_required' => 'Purchase order required',
        'proforma_required' => 'Proforma invoice required',
        'purchasing_process' => 'Purchasing process',
        'usual_payment_method' => 'Usual payment method',
        'observed_payment_days' => 'Observed payment term',
        'origin' => 'Source',
        'observed_days_short' => 'Observed term',
        'payment_method' => 'Payment method',
    ],
    'helpers' => [
        'locale' => 'Quotes, invoices, contracts, mission documents and their e-mails are sent in this language.',
        'encrypted' => 'Encrypted in the database.',
        'encrypted_plural' => 'Encrypted in the database.',
    ],
    'validation' => [
        'nif' => 'The NIF has 15 to 20 digits, with no spaces.',
    ],
    'units' => [
        'days' => 'days',
        'days_short' => 'd',
    ],
    'infolist' => [
        'no_notes' => 'No notes.',
    ],
    'table' => [
        'empty_heading' => 'No companies',
        'empty_description' => 'Add your first client or prospect to start tracking.',
        'legal_form' => 'Form',
        'contacts' => 'Contacts',
        'proforma' => 'Proforma',
        'updated_at' => 'Updated on',
    ],
];
