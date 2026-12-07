<?php

return [
    'title' => 'Contacts',
    'model_label' => 'contact',
    'plural_model_label' => 'contacts',
    'sections' => [
        'identity' => 'Identity',
        'contact_details' => 'Contact details and roles',
    ],
    'fields' => [
        'locale' => 'Language of documents and e-mails',
        'locale_company' => 'Same as the company',
        'company' => 'Company',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'job_title' => 'Job title',
        'email' => 'Email',
        'phone' => 'Phone',
        'is_signatory' => 'Authorized signatory',
        'is_billing_contact' => 'Billing contact',
    ],
    'helpers' => [
        'locale' => 'Quotes, invoices, contracts, mission documents and their e-mails are sent in this language.',
        'encrypted' => 'Encrypted in the database.',
    ],
    'table' => [
        'empty_heading' => 'No contacts',
        'empty_description' => 'Contacts appear here once they are linked to a company.',
        'is_signatory' => 'Signatory',
        'is_billing_contact' => 'Billing',
        'retention' => 'Retention',
    ],
    'retention' => [
        'anonymized' => 'Anonymized',
        'to_anonymize' => 'To anonymize',
        'flagged_tooltip' => 'Prospect with no contact for the retention period (flagged on :date)',
    ],
    'compliance' => [
        'export_json' => 'Export their data (JSON)',
        'export_pdf' => 'Export their data (PDF)',
        'group' => 'Personal data',
        'anonymize' => 'Anonymize',
        'anonymize_heading' => 'Anonymize this contact',
        'anonymize_description' => 'Name, job title, email, phone and interaction notes are erased, including from the activity log. Invoices, credit notes and payments remain intact (10-year retention). This operation is permanent.',
        'anonymize_submit' => 'Anonymize permanently',
        'anonymize_failed' => 'Anonymization not possible',
        'anonymized' => 'Contact anonymized',
        'download' => 'Download',
    ],
];
