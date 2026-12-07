<?php

/*
| Interface languages. Adding a language: add an entry here, then lang/<code>/ (every file of
| lang/fr) and resources/help/<code>/. The parity tests walk this list, so an incomplete language
| fails the CI with the missing keys. See docs/translations.md.
|
| - label: name of the language in that language (shown in the language picker)
| - dir: writing direction, "ltr" or "rtl" (Arabic, Hebrew...); Filament flips its layout and the
|   theme uses logical CSS properties (start/end), so no extra work is needed
*/

return [

    'default' => 'fr',

    // Language of the documents and e-mails sent to clients (quotes, invoices, contracts,
    // reminders, reports...), whatever the user's interface language: Algerian business documents.
    'documents' => 'fr',

    'available' => [
        'fr' => ['label' => 'Français', 'dir' => 'ltr'],
        'en' => ['label' => 'English', 'dir' => 'ltr'],
    ],

];
