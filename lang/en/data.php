<?php

return [
    'navigation' => 'Demo data and reset',
    'title' => 'Demo data and reset',
    'demo' => [
        'heading' => 'Demo data',
        'help' => 'A fictitious event agency, in your interface language: companies, contacts, services, opportunities, quotes, invoices, payments, a credit note, a mission and a proposal. No account is created and no setting changes: the documents carry your identity as it is. They take real numbers, which a reset starts again from 1.',
        'not_empty' => 'Demo data can only be loaded into an empty database.',
        'action' => 'Load demo data',
        'modal_description' => 'Fictitious records are added to your empty database. Remove them later with the reset.',
        'done' => 'Demo data loaded',
    ],
    'reset' => [
        'heading' => 'Reset',
        'erased' => 'Erased: companies, contacts, exchanges, requests, opportunities, quotes, invoices, credit notes, payments, contracts, documents, missions, their files, and the numbering, which starts again from 1.',
        'kept' => 'Kept: accounts, settings, templates, pipeline stages, the processing register, the activity log and the backups.',
        'retention' => 'Accounting records must be kept for 10 years. Never erase real invoices without a copy you keep.',
        'action' => 'Reset the data',
        'modal_description' => 'A backup is taken first; nothing is erased if it fails. Folio is unavailable during the operation. Restoring that backup brings everything back.',
        'catalogue' => 'Also erase the service catalogue',
        'acknowledge' => 'I know that accounting records must be kept for 10 years',
        'type_word' => 'Type :word to confirm',
        'word' => 'ERASE',
        'queued' => 'Reset requested',
        'safety_failed' => 'The backup of the current state failed: nothing was erased.',
        'interrupted' => 'The reset was interrupted. Check the data, then try again.',
        'state' => [
            'pending' => 'A reset is queued or running. It starts within a minute.',
            'done' => 'The data was reset.',
            'failed' => 'The reset failed.',
        ],
    ],
];
