# Folio security: technical choices

This document describes the security measures Folio enforces in code, grouped by area. The requirements are in `docs/specification.md` (section "Security and personal data"). To report a vulnerability, see `SECURITY.md`.

## Access

- No public page, except accepting an invitation (`/invitations/{token}`, see "Account management"): `/` and any unknown URL redirect to `/app/login`
- No sign-up and no password reset; the first account is created with `php artisan folio:create-owner` (refused as soon as an account exists), the following ones by invitation
- MFA required (TOTP app + backup codes): without MFA, every panel page redirects to its setup
- TOTP secret encrypted (`encrypted`), backup codes hashed then encrypted
- Second factor by e-mail code as a user's choice next to the app: 6 digits, valid 10 minutes, stored hashed in the cache, single use, destroyed after 5 wrong tries per account and session (counted atomically before the check, so parallel requests cannot exceed it and someone holding the password cannot burn the real user's tries), at most 2 sends per minute, sent at once in the user's language (subject without the code, not queued, never logged); not offered while the mail server is not configured; a mail failure is a refusal, not an error; turning it on or off needs a code sent to the mailbox, is logged in `security` and alerted by e-mail
- "MFA configured" for panel-adjacent routes (backup, export, upload, help captures) means app OR e-mail method, through one check
- Reset of a user's second factor (both methods removed, sessions closed, remember token renewed, logged, alert to the other owners and to the account itself): owner-only, never on oneself, never on another owner from the interface; owners and any account from the console (`folio:reset-mfa`)
- Rate limit: 5 attempts per minute (Filament), then escalating per-IP lockout: 1 min after 5 failures, 15 min after 10, 1 h after that (failures counted over 24 h, password and MFA code combined)
- Passwords hashed with Argon2id (driver fixed in `config/hashing.php`, not in `.env`), 12 characters minimum with an uppercase letter, a lowercase letter and a digit
- 8 h session, encrypted, `HttpOnly` cookie, `SameSite=Lax`, `Secure` in production

## Roles and authorization

- Four roles (`users.role`): owner, accountant, read-only administrator, sales. The role is not mass-assignable
- One access matrix: each role has none, read or write on each area (CRM, sales, missions, accounting, catalogue, activity log, settings). The "may handle invoices" box (`users.can_invoice`) gives write on accounting to sales and accountants only; a read-only administrator never writes
- Every model policy derives from the area of its model; status rules (draft only, frozen once issued) come on top. Nobody deletes permanently (soft delete only). Invoicing from a quote needs write on accounting too
- Screens reached by URL per role, money widgets and tax deadlines of the dashboard limited to the roles that see accounting
- Account management, settings, backups, data export and reset, other users' sessions: owner only, checked explicitly
- Settings pages (NIF (tax ID), RIB (bank account identifier)) reserved to the owner
- Kanban: `moveCard` is a public Livewire method whose authorization hook (`authorizeCardMove`) is empty in Flowforge; Folio checks the `update` policy there. Flowforge already rejects stages absent from the board
- A pipeline stage that holds opportunities (even deleted ones) cannot be deleted
- The contact of an opportunity must belong to the chosen company (server-side check)

## Account management ("Paramètres > Utilisateurs", Settings > Users)

- "Utilisateurs" (Users) and "Invitations" screens reserved to active owners; nobody acts on their own account
- Invitation: address, name and role. The owner never chooses another person's password: the invitee sets it (`Password::defaults()`) when opening the link
- Signed link valid for 48 h, single use; only the SHA-256 of the token is stored (column excluded from the export); the link is shown only once to the inviter and sent by e-mail, encrypted in the queue; never written to the log
- Invalid, expired, revoked or already used link: same response (410), 10 attempts per minute, no caching
- Acceptance under `lockForUpdate`: two simultaneous clicks create only one account
- MFA enforced at the new account's first login (as for everyone)
- Acting user's password asked again (5 attempts per minute, failures logged) before invitation, role change, deactivation, reactivation, deletion and revocation
- Never without an active owner: the last owner can be neither deleted, nor demoted, nor deactivated. The acting user and the owners are re-read under lock (id order), so a stale in-memory object bypasses nothing
- Deactivation: account kept for history, sessions deleted, `remember_token` renewed, panel access denied (`canAccessPanel`)
- Deletion reserved to accounts with no trace in the log
- "Sécurité" (Security) log entry for every action; the other owners are notified by e-mail

## Encrypted data and activity log

| Data | Encryption |
| --- | --- |
| Company NIF and notes, contact e-mail and phone, exchange summary | `encrypted` cast (`text` columns, no search or sorting possible) |
| The auto-entrepreneur's NIF and RIB (settings) | `IdentitySettings::encrypted()` |

The activity log (`activity_log`, spatie/laravel-activitylog) is not encrypted. To avoid copying the fields above in clear text, `App\Models\Concerns\LogsModelActivity` excludes them and only records their names under `champs_chiffres` (encrypted fields); the settings pages record the names of the changed fields, never their values (`ActivityLogTest`, `SettingsPagesTest`). The log is viewed under "Paramètres > Journal d'activité" (Settings > Activity log), with no write action.

The logo (PNG or JPG, 2 MB at most) is stored on the private `local` disk under a UUID name; a removed or replaced logo is deleted.

## Sales: quotes, proformas, PDFs and e-mails

- DEV-/PRO- number assigned at issuance only, through a `document_counters` row locked (`lockForUpdate`) inside the issuance transaction: a cancelled issuance gives its number back
- Accepted, refused or expired quote locked (document and lines); a numbered document is never deleted; status, number and dates are outside `$fillable`
- Totals recomputed server-side (brick/math, rounded to the cent), never taken from the form
- Quote contact and opportunity checked: they must belong to the chosen company
- Signed quote: PDF, PNG or JPG, 10 MB at most, UUID name and extension derived from the real type, private `local` disk (`signed-quotes/`), downloaded through an authenticated action (owner and accountant)
- PDF: escaped Blade view; dompdf without PHP, without JavaScript, without remote access, only the `data://` protocol allowed; logo embedded only if it is really PNG or JPG (an SVG is ignored); settings color accepted only in `#rrggbb` format
- E-mail template: sandboxed Twig (`if`, `for`, `set` tags, allow-listed filters, no function or method, context made of strings); rendered text escaped line by line

## Invoicing: invoices, credit notes, payments

- FAC- and AV- numbers assigned at issuance only, with no gap or duplicate under concurrency: counter locked first (`lockForUpdate`, never INSERT IGNORE on an existing row, a source of InnoDB deadlocks), creation of the year's counter replayed on deadlock (`TRANSACTION_ATTEMPTS`)
- Issued invoice frozen at the model level: only status and payment and credit-note totals change; lines frozen; no deletion; the policy hides edit and delete
- Payments and credit notes: accounting records, neither editable nor deletable; a payment can be cancelled only once, with a reason, and drops out of the totals
- Amounts: never more than the remaining balance (payment, credit note), never zero, at most two decimals, payment never dated in the future; checks run inside the transaction that locks the invoice
- Negative price reserved to deposit-deduction lines, set by the server and absent from the form
- Payment attachment: PDF, PNG or JPG, 10 MB at most, UUID name and extension derived from the real type, private `local` disk (`payment-proofs/`), deleted if the payment is rejected, downloaded through an authenticated action
- Accountant read-only: no creation, issuance, payment or credit note; PDFs and attachments viewable
- Invoice and credit note PDF: same protections as the quote (escaped view, dompdf without PHP or remote access)

## Editable templates and contracts

- Twig is the only rendering engine for entered text; never `Blade::render()` nor `{!! !!}` on user input. Sandbox: three tags (`if`, `for`, `set`), ten filters, no function, no method, no object property; `attribute()` rejected on the token stream (Twig compiles it into a property access)
- The context contains only arrays of strings (never an Eloquent model or a `BigDecimal`); checked on every render
- Rich editor HTML: entities are decoded inside `{{ }}` and `{% %}` only (`normalize`), then the sandbox applies; on output, a tag allow-list and no attributes (`sanitizeHtml`)
- The only unescaped displays of template content: the terms (CGP) and contract PDFs and the contract page, all after `sanitizeHtml`; preview in an `<iframe sandbox srcdoc>`
- A template can be saved only if it compiles against the sample context; version history is never rewritten (restoring creates a new version)
- `CTR-YYYY-NNN` numbers (contracts and NDAs) assigned at issuance through `DocumentNumberer`; addenda `{parent}-A{n}` counted under the parent's lock, numbers of cancelled addenda kept
- Issued contract frozen at the model level (only status, signed version and cancellation reason change); signed or cancelled contract immutable; no deletion of a numbered contract; correction by addendum or cancellation. Kept 10 years, never anonymized
- Signed version: PDF, PNG or JPG, 10 MB at most, UUID name, private disk (`signed-contracts/`), deleted if the upload is rejected, downloaded through an authenticated action
- Accountant read-only on templates and contracts
- Signed acceptance report (PV) and signed time sheet: PDF, PNG or JPG, 10 MB at most, UUID name, private disk (`acceptance-reports/`, `time-sheets/`), deleted if the upload is rejected, downloaded through an authenticated action
- Signed PV frozen at the model level (only the reservations-lifted date changes); time entries attached to a validated time sheet locked against edit and deletion
- PVs, intervention reports and progress updates rendered from sandboxed Twig templates; the only unescaped display: the template HTML, after `sanitizeHtml`, in `MissionDocumentPdf`
- Balance invoice and time-and-materials invoice: created as drafts without a number (numbering at issuance); accountant read-only on all Missions pages

## Multi-page documents (proposals)

- **Entered text**: every block field goes through `App\Documents\Blocks\BlockText`: sandboxed Twig
  (`TemplateRenderer`), then `TemplateSource::sanitizeHtml` (formatting tags only,
  no attribute). The Blade views of the blocks are written in code; no view is built
  from user input.
- **Fields to complete `[...]`**: detected before Twig rendering, counted afterwards. A document cannot
  be finalized while any remain. A `[...]` coming from a variable is not counted.
- **PDF engine (mPDF)**: no remote resource is loaded, since entered text no longer has
  attributes (`src`, `href`, `style`). The brand colors are validated (`#rrggbb`) before entering
  the CSS. Working folder outside the private disk (`storage/framework/mpdf`), never served.
- **Preview**: `GET /app/documents/{document}/apercu.pdf` goes through the panel middlewares, plus
  `EnsureMultiFactorAuthenticationIsEnabled` (Filament only enforces it on its own pages) and a check in
  the controller; `view` policy (owner only), `no-store` and `nosniff` response. A finalized
  document is served only after checking the SHA-256 hash of its file.
- **Viewer**: pdf.js 4.10.38 self-hosted (`public/js/pdfjs`, hashes in `VERSION.md`,
  verified by an automated test), loaded as a module from the same origin, `isEvalSupported: false`. The CSP
  was not relaxed: no iframe, no `<object>`, no inline script.
- **SVG logo**: accepted for the brand, sanitized by `enshrined/svg-sanitize` on save
  (scripts, event handlers, `foreignObject`, remote references removed), then again
  each time it is served (`/brand/logo`) or placed in a PDF: a file dropped in by other means stays
  harmless. Every `image/svg+xml` response gets the policy `default-src 'none'; style-src
  'unsafe-inline'; sandbox`. An SVG the PDF engine cannot draw is replaced by the monogram.
- **PDF pipeline hardening**: logo path limited to the `branding/` folder for PDFs too; no image
  embedded in an SVG logo; mPDF fallback folder private (0700, owner checked, no symbolic
  link); PDF hash re-checked when the e-mail is sent; public logo route rate-limited.
- **Livewire**: `payload.max_nesting_depth` goes from 10 to 30 (`config/livewire.php`), because the rich
  text editor placed in a block sends a deep tree. `max_size` (1 MB) remains the request limit.

## Dashboard, dunning and tax

- No automatic sending: the nightly command only creates drafts (no call to `Mail`); sending requires the owner to click "Relire et envoyer" (review and send), once per draft, under lock, and refuses an invoice that was settled in the meantime
- Draft recipient encrypted in the database and absent from the activity log (like the body); address validated before sending; e-mail in the encrypted queue, queued after the transaction commits
- Dunning texts rendered by sandboxed Twig; formal notice cleaned by `sanitizeHtml` before the PDF
- Accountant read-only: sees the dunning items, cannot send, dismiss or mark as posted; Dunning and Deadlines settings pages closed
- Revenue book CSV export neutralized against formula injection (text starting with `=`, `+`, `-`, `@`, tab or carriage return is prefixed with an apostrophe); downloaded through an authenticated panel action (MFA)
- Revenue on the dashboard, the Payments page and the revenue book comes from the same non-cancelled payments, amounts in `BigDecimal` (never float, except the chart series at the display boundary)

## Backups and full export

- Nightly backup of the database (native dump and portable dump) and of `storage/app/private`, archive encrypted with enforced AES-256 (`encryption: aes256`, never a weaker fallback) using `BACKUP_ARCHIVE_PASSWORD`; without a password, the backup fails outside the development machine
- Off-site copy over SFTP: dedicated account, key authentication, server fingerprint verified (`BACKUP_SFTP_HOST_FINGERPRINT`), files and folders with private visibility; optional local copy outside the backed-up folder
- Retention 7 days, 4 weeks, 12 months; e-mail on backup or cleanup failure, and if the latest backup is more than one day old
- Restore test: refused in production and on the working database; checks AES-256 encryption, password, native dump, SHA-256 of each file, code compatibility, `APP_KEY`, row counts, `BigDecimal` totals and decryption of every encrypted field
- Full export reserved to the owner (page and route), password asked again, operation recorded in the `compliance` log; account secrets (password, MFA, backup codes, `remember_token`) never exported
- Export archive on the private disk (UUID name), excluded from backups; downloaded through a one-hour signed link bound to the account, MFA required, `Cache-Control: no-store`, archive deleted after sending and purged hourly otherwise; CSVs neutralized against formula injection

## API

Details in `docs/api.md`.

- Off by default (404 on every path of `/api`), turned on by the owner with the password.
- Tokens: random, shown once, SHA-256 fingerprint stored, explicit permissions, expiry of a
  year at most, optional IP list. Sent in the `Authorization` header only.
- A token is revoked for good when its creator is disabled or no longer owner. It is also refused
  when its fingerprint is missing from `storage/app/api/token-seals.json` (outside database and
  backups), so that loading an older database cannot revive a revoked token.
- The full export and the dump Folio restores from leave the tokens out (the native database dump
  holds fingerprints only, useless without the seal file); a restore or a data reset destroys
  the tokens and turns the API off.
- Each kind of data has its permission: tax identifiers and addresses (`companies:details`), phones
  (`contacts:details`), amounts (`quotes:read`, `invoices:read`, `contracts:read`, `payments:read`). Notes and
  attached files never leave; the PDF of quotes and invoices needs `documents:read`.
- Writing needs a permission ending in `:write`. Documents are limited to drafts (`App\Support\Api\ApiDrafts`,
  `ApiInvoices`): no deletion, no change to an issued document. Final actions (`ApiActions`: issue,
  refuse, send, accept, collect) have one permission each, go through the same actions as the panel, require the
  expected total, and are limited per token and per day; the owners are told when the limit is reached. A quote is
  sent to its own contact only. The signed file is checked by content and stored under a UUID on the private disk. Companies and contacts
  can be changed (`ApiRecords`), never over a change made since the client read them; the log names the fields, not
  the values. Bodies are JSON, bounded, with known fields only (`App\Support\Api\ApiInput`); template
  marks are refused, since texts end up in e-mails rendered by the template engine.
- No session, no cookie, no CORS; `Cache-Control: no-store`; rate limits per token and per address
  for refused attempts.
- Responses are built field by field (`App\Support\Api\ApiPayload`), never from a whole model.
- Activity log: on and off, token creation and revocation, each write, one use entry per token and per
  day, without token value or address. Every owner, the author included, is alerted by e-mail when a token is
  created. Recovering a compromised account includes revoking its tokens in **Settings > API**.

## HTTP headers

The global middleware `App\Http\Middleware\SecurityHeaders` adds them to every response, including redirects and errors. They are covered by automated tests.

| Header | Value |
| --- | --- |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains`, over HTTPS only (`SECURITY_HSTS`) |
| `Content-Security-Policy` | see below |
| `X-Frame-Options` | `DENY` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | camera, microphone, geolocation, payment, USB disabled |
| `Cross-Origin-Opener-Policy` | `same-origin` |
| `X-Robots-Tag` | `noindex, nofollow, noarchive` (and `public/robots.txt`: `Disallow: /`) |

### Content-Security-Policy

```text
default-src 'self'; script-src 'self' 'nonce-...' 'unsafe-eval'; style-src 'self' 'unsafe-inline';
img-src 'self' data: blob:; worker-src 'self' blob:; font-src 'self' data:; connect-src 'self'; form-action 'self';
frame-ancestors 'none'; base-uri 'self'; object-src 'none'
```

A random nonce is generated on every request and passed to Livewire and Filament through `Vite::useCspNonce()`. No external resource is allowed.

**Relaxations, needed by Filament 5 and Livewire 4:**

1. **`'unsafe-eval'` in `script-src`.** Without it, Alpine cannot evaluate any expression (`x-data`, `x-bind`...), and the login form stays blocked. Livewire's `csp_safe` mode (Alpine's CSP build) was tried: it fails on Filament's expressions, which use globals such as `JSON` ("Undefined variable: JSON"). The risk is limited: no inline script runs without the nonce, and no external source is allowed.
2. **`'unsafe-inline'` in `style-src`.** Filament injects `<style>` tags without a nonce and many `style` attributes.
3. **`blob:` in `worker-src`.** FilePond, used by Filament's file upload fields (logo, favicon, attachments), builds its image-processing workers from `blob:` URLs; pdf.js (document preview) loads `pdf.worker.min.js` from the site. Without `worker-src`, browsers fall back to `script-src`, which allows neither `blob:` nor, for some, workers at all. The risk is limited: a `blob:` worker can only be created by a script already running in the page, which itself needs the nonce or to come from the site.

Re-evaluate at every Filament version upgrade: if Filament becomes compatible with Alpine's CSP build, enable `csp_safe` in `config/livewire.php` and remove `'unsafe-eval'`.

## Production

- `APP_DEBUG=false`, `.env` outside the web root (site root on `public/`), permissions `600`.
- `URL::forceScheme('https')` in production; trusted proxies limited to the range set in `TRUSTED_PROXIES` (see `docs/deployment.md`).
- Larastan on every push, `composer audit` on every push and daily (GitHub Actions, separate job), Dependabot weekly.
