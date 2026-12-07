# Translations

Folio's interface is available in several languages, chosen by each user in their profile.
French is the default language; English is complete.

Documents sent to clients (quotes, proformas, invoices, credit notes, contracts, proposals,
mission documents, reminders and their e-mails) are written in the client's language:

- each company and contact has a language (empty: the company's, then `locale.documents`);
- a document takes its language when it is issued (`locale` column) and keeps it afterwards;
  documents issued before this feature are French;
- rendering goes through `Locales::forDocuments($callback, $record->documentLocale())`; nested calls
  without a language keep the language of the document being rendered;
- printed texts are in `lang/<locale>/client_documents.php`; Algerian legal mentions (VAT mention,
  amount in words) are always printed in French, followed by their translation (`LegalMentions`);
- templates exist per language (same `key`, one row per `locale`); `Template::forKey($key, $locale)`
  falls back to the default language and the send windows warn the owner first
  (`Template::missingLanguageWarning()`).

## Adding a language (Arabic, for example)

1. Add an entry to `config/locales.php`: code, label in the language itself, writing direction
   (`'ar' => ['label' => 'العربية', 'dir' => 'rtl']`).
2. Copy `lang/en/` to `lang/<code>/` and translate every value (keep the keys).
3. Copy `resources/help/en/` to `resources/help/<code>/` and translate the help topics.
4. Run `composer check`: `TranslationParityTest` lists every missing key or help topic.
5. Right-to-left languages: Filament mirrors its layout from its own translations
   (`filament-panels::layout.direction`); the Folio theme only uses logical CSS properties
   (`inset-inline-start`, `text-align: end`...), so nothing else changes. For Arabic, also bundle
   an Arabic font under the SIL Open Font License (the interface fonts have no Arabic glyphs).
6. Plurals: use `trans_choice()` with the language's plural forms (Arabic has six).

## Conventions for code

- Every string shown in the interface goes through `__()` (or `trans_choice()`): labels,
  headings, descriptions, placeholders, helper texts, notifications, validation messages,
  table columns, actions, empty states, enum labels, user-facing exception messages, e-mails sent
  to users of Folio.
- Keys are English, lowercase, snake_case, grouped by domain: `__('invoices.fields.due_on')`,
  `__('invoices.actions.issue')`, `__('invoices.notifications.issued')`. One file per domain in
  `lang/<locale>/<domain>.php`; shared words in `lang/<locale>/common.php`.
- The French value is the exact text used before (tests compare French output).
- Placeholders use Laravel's `:name` syntax: `__('invoices.overdue_days', ['days' => $days])`.
- Filament static properties cannot call `__()`: use the methods instead
  (`getNavigationLabel()`, `getModelLabel()`, `getPluralModelLabel()`, `getTitle()`,
  `getNavigationGroup()` returning `__('themes.<key>')`).
- Client documents: printed texts through `__('client_documents.*')`, rendered inside
  `Locales::forDocuments()`. Template texts (Twig) are translated by adding the template in the
  other language, not through lang files.
- Not translated: activity log descriptions stored in the database, internal registers kept in
  French (revenue book, processing register), and code comments (English only).
