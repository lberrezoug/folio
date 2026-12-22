# Folio: specification

Reference document for the application. The texts and mentions of the commercial documents are in `docs/sales-kit.md`; deployment is in `docs/deployment.md`.

## Technical choices

Folio is built with Laravel 13 and Filament 5 and runs as a single Docker image behind a reverse proxy.

| Layer | Choice | Why |
| --- | --- | --- |
| Backend | PHP 8.4, Laravel 13 | Security fixes until Q1 2028; short annual upgrade cycle |
| Interface | Filament 5 (Livewire, Alpine.js, Tailwind) | Ready-made tables, forms, filters, dashboards and settings pages |
| Database | MariaDB 10.11 | Transactions and locks for numbering; same engine in development, CI and production |
| Two-factor authentication | Filament's built-in MFA (TOTP app + recovery codes, or a code sent by e-mail), made mandatory on the panel | No access without a second factor |
| Encryption | Eloquent `encrypted` casts on sensitive fields | Unreadable even if the database leaks |
| Editable templates | Twig in sandbox mode (SecurityPolicy), never Blade | Blade executes PHP; an editable template must stay sandboxed |
| PDF | dompdf and mPDF | No system dependency beyond PHP |
| Settings | spatie/laravel-settings | Identity, legal mentions, counters editable in the interface |
| Audit log | spatie/laravel-activitylog | Who changed what and when |
| Backups | spatie/laravel-backup, encrypted archives | Database + files, copy off the host |
| Scheduled tasks | Laravel scheduler + database queue, a single entry | Reminders, dunning, backups |
| Deployment | Docker image published on a container registry, installed with `install.sh` | The server receives no source code and no build tool |

### Portability

- No MariaDB-specific SQL function is needed by the business rules; MariaDB features (triggers, CHECK) may be used where useful, with tests.
- Configuration entirely in `.env`; files stored through a Laravel "disk" (local by default, S3-compatible possible).
- Full data export in JSON and CSV from the interface.
- Business rules documented and covered by tests.

## Functional modules

Each module is a Filament resource: everything that is a setting, a text or a template can be edited from the interface. Only issued invoices are locked, and they are corrected with a credit note.

| Module | Functions | Editable from the interface |
| --- | --- | --- |
| Settings | Identity, NIF (tax ID), auto-entrepreneur card no., RIB (bank account identifier), logo, colors, legal mentions, prefixes and counters, annual ceiling, default payment terms | Everything |
| CRM | Companies, contacts, full client record, origin, exchange history, next actions | Everything, plus the record's fields |
| Pipeline | Opportunities in draggable columns ("Contacté" (contacted) -> "Payé" (paid) / "Perdu" (lost)), estimated amount, probability | Stages, order, labels |
| Catalog | Packaged offers, fixed-price, daily and monthly services, rates | Everything |
| Quotes and proformas | Creation from an opportunity, catalog lines, PDF, e-mail sending, upload of the scanned signed quote, conversion to an invoice | Until accepted |
| Contracts | Contract, addenda, non-disclosure agreement (NDA) written by the owner and attached as a PDF; versioned terms (CGP) or the owner's own PDF | A signed document is archived as is |
| Missions | Schedule, tasks, time spent, intervention reports, time sheets, acceptance reports (PV), launch and closing checklists | Everything |
| Invoicing | Deposit, balance, time-and-materials, credit note; number assigned at issuance, with no gap; partial payments; automatic status | Drafts only; an issued invoice is frozen |
| Dunning | Reminders at D+1, D+15, D+30 proposed as drafts to validate, formal notice as PDF | Schedule and texts |
| Templates | E-mails and documents with variables ({{ client.raison_sociale }}, {{ facture.total }}), preview, version history | Everything |
| Documents | Attachments per client and mission, stored outside the web folder | Add, delete (except accounting documents) |
| Dashboard | Revenue collected for the month and year, remaining room under the 5,000,000 DA (Algerian dinar) ceiling, estimated IFU (single flat-rate tax), weighted pipeline, overdue invoices, conversion rate, today's actions | Period, targets |
| Tax | Book of collected revenue, CSV/PDF export by month, deadline reminders | Deadlines |
| Compliance | Processing register, export of a contact's data, anonymization after the retention period | Retention periods |
| API | Optional API (`/api/v1`) giving another program the clients, contacts, quotes, invoices, contracts, missions and tasks, without tax identifiers, and letting it prepare draft quotes, missions and invoices; one permission per kind of data; off by default (`docs/api.md`) | On or off, tokens, sharing per company |
| Administration | Four roles (owner, accountant, read-only administrator, sales), any number of accounts per role, invitations, per-user invoicing right, audit log, active sessions | Users and roles |

Built-in accounting rule: an issued invoice can be neither modified nor deleted; it is kept for 10 years even if the contact requests erasure of their data.

## Architecture

```text
Internet --443--> reverse proxy (HTTPS, WAF)
                                    +-> Folio (Laravel 13 + Filament 5, 2FA, encrypted fields)
                                          +-> MariaDB (dedicated database, not exposed)
                                          +-> Private files (outside the public folder, authenticated route)
                                          +-> Scheduler (dunning, reminders, queue) --> outgoing SMTP
AES-256 encrypted backup every night --> off-site copy (SFTP)
```

Folio runs in Docker behind a reverse proxy (see `docs/deployment.md`). Only the encrypted backup and outgoing e-mail leave the host.

## Security and personal data

The measures the code enforces are listed in `docs/security.md`. This section states the requirements.

### Access

- HTTPS on a dedicated domain, provided by the reverse proxy; HTTP redirected to HTTPS
- No public page: every URL redirects to the login, except `/api`, which answers 404 until the owner turns the API on, then asks for a token; `X-Robots-Tag: noindex` header and a closed `robots.txt`
- No self-registration: accounts are created by the owner, by invitation
- Mandatory two-factor authentication: authenticator app (TOTP) with recovery codes kept offline, and/or a code sent by e-mail
- Login rate limiting (5 attempts per minute, then escalating lockout), passwords hashed with Argon2id
- 8 h session; `Secure`, `HttpOnly` and `SameSite=Lax` cookies; the password is asked again to export, anonymize or change a security setting
- E-mail alert on every login from a new device and after repeated failures; active sessions page with revocation
- Optional restriction to an IP list or to a country, at the reverse proxy

### Application

- Headers: Content-Security-Policy compatible with Filament and Livewire, X-Frame-Options DENY, Referrer-Policy, Permissions-Policy
- Eloquent and the query builder only, no raw SQL queries with entered data; Blade escaping by default, never `{!! !!}` on entered data
- Editable templates rendered by sandboxed Twig, with an allow-list of variables, filters and methods
- Uploaded files: PDF, PNG or JPG, 10 MB maximum, renamed to UUID, stored in `storage/app/private` and served through an authenticated route
- `APP_DEBUG=false` in production; `.env` outside the public folder
- Pinned dependencies (`composer.lock`); `composer audit` and PHPStan on every push through GitHub Actions; Dependabot enabled
- Audit log viewable but not editable from the interface

### Data at rest and backups

- Fields encrypted by Eloquent: companies' NIF and notes, contacts' phones and e-mails, exchange summaries, the issuer's NIF and RIB
- `APP_KEY` is the key for all this encryption: keep an offline copy (password manager and paper); without it, the encrypted data is lost
- Nightly backup by spatie/laravel-backup: database and files, AES-256 encrypted archive, copied off the host (SFTP)
- Retention: 7 daily, 4 weekly, 12 monthly archives; accounting records are kept 10 years
- E-mail alert if a backup fails; restore test every month on a separate machine

### Law 18-07 (personal data protection, Algeria)

These points are the responsibility of the organisation that runs Folio:

- Declare the processing to the ANPDP before going live
- Minimization: name, job title, business contact details, sales history; no sensitive data
- Retention: prospects with no interaction for 3 years (configurable) are flagged for anonymization; clients are kept for the duration of the relationship, accounting records for 10 years
- Data subject rights: export and anonymization per contact from the interface
- The host, as data processor, is listed in the processing register
- A program allowed to read the API is a recipient: record it in the register, with its purpose and retention, and check the transfer rules if it is hosted abroad
- Have a written procedure for a breach: isolate, assess, notify the ANPDP and the persons concerned within the legal deadlines

### Operating recommendations

- Update Laravel, Filament and the other dependencies every month; apply security fixes within 7 days
- Raise the PHP version in the Docker image every year
- Monthly review: audit log, active sessions, restore test

## Evolution

- Arabic interface (right-to-left is already supported by the layout).
- Passkeys as a second factor, next to the authenticator app.
- Micro-import (ANAE domain 080000): goods, stock and customs documents.
- Freeze the issuer identity on each issued invoice.
