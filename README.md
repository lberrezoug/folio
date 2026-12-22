<div align="center">

# Folio

**A self-hosted back office for Algerian auto-entrepreneurs: CRM, quotes, invoices, contracts, missions and a revenue dashboard, in one application you own.**

[![Release](https://img.shields.io/github/v/release/lberrezoug/folio?color=2858B8)](https://github.com/lberrezoug/folio/releases)
[![CI](https://github.com/lberrezoug/folio/actions/workflows/ci.yml/badge.svg)](https://github.com/lberrezoug/folio/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-14233A)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)](#tech-stack)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](#tech-stack)
[![Filament](https://img.shields.io/badge/Filament-5-FDAE4B)](#tech-stack)
[![MariaDB](https://img.shields.io/badge/MariaDB-10.11-003545?logo=mariadb&logoColor=white)](#tech-stack)
[![Docker](https://img.shields.io/badge/deploy-Docker-2496ED?logo=docker&logoColor=white)](#quick-start)

[Features](#features) | [Screenshots](#screenshots) | [Quick start](#quick-start) | [Documentation](#documentation) | [Security](#security) | [How it is built](#how-it-is-built) | [Contributing](#contributing)

<img src="docs/images/dashboard-light.png" alt="Folio dashboard: revenue against the annual ceiling, to-do list, collections and pipeline" width="92%">

</div>

## What is Folio

Folio runs the whole client journey of a one-person business, from the first contact to the final payment,
in a single application that you host yourself:

```
Inbound request -> Prospect -> Opportunity -> Quote -> Contract -> Mission -> Invoice -> Payment
```

It follows the rules of the Algerian **auto-entrepreneur** status out of the box: amounts in dinars (DA), no
VAT (with the legal mention), an annual revenue ceiling with alerts, and the IFU tax estimated from collected
revenue. Every rule (ceiling, IFU rate and minimum, numbering, legal texts) is a setting, never hard-coded.

**Who it is for.** Anyone who sells services under this status. The owner declares a main activity and up to
four secondary ones from the official ANAE list of service activities, and Folio offers matching document
templates and typical services. Goods resale (micro-import) is not supported yet.

**Languages.** The interface is available in French and English, chosen per user. Documents and e-mails sent to
a client are written in that client's language; Algerian legal mentions always stay in French, with their
translation.

## Features

**Prospecting**
- Inbound requests: website forms and e-mails to a dedicated mailbox (IMAP over TLS) become requests. Nothing is
  linked to a contact automatically: you create a prospect, attach the request, open an opportunity, or discard it.
- Companies, contacts and an interaction history (calls, e-mails, meetings, visits).
- Meeting minutes: structured notes with decisions and actions, a PDF, and an e-mail draft to the contact.
- Opportunities on a Kanban pipeline, with weighted amounts and a dated next action.

**Sales and invoicing**
- Service catalogue, quotes and proformas, with totals computed on the server and written in words.
- Invoices, deposit and balance invoices, credit notes and payments with proofs. Numbers (`DEV-`, `PRO-`,
  `FAC-`, `AV-`, `CTR-`) are given at issue time with no gap and no duplicate, even under concurrent use. An
  issued invoice is immutable: it is corrected by a credit note.
- Dunning: overdue invoices get reminder drafts (day 1, 15, 30 by default). Nothing is sent before you approve it.
- Revenue book by month or year, exported as CSV and PDF.
- Document layouts, saved per document type: a default style and three variants, or a free editor to place every
  element on the page. Choose which identity details the header shows and how they are labelled, and print a
  stamp and signature image (a PNG with a transparent background) where you want it.

**Missions and documents**
- Missions with checklists, time tracking, time sheets, acceptance reports and intervention reports (with
  materials and attachments).
- Mission sheets: kick-off sheet, delivery note and closing sheet, as forms with a PDF, frozen once issued.
- Contracts, amendments and NDAs written outside Folio and attached as signed PDFs; Folio numbers and follows them.
- Multi-page commercial proposals built from blocks, with a live PDF preview.
- Editable templates in a sandboxed Twig, with a version history, and a generic kit in French and English.

**Dashboard**
- Revenue collected against the annual ceiling (alerts at 80 % and 95 %), a year-end projection and the estimated IFU.
- A "to do today" list: new requests, reminders to review, due actions, overdue invoices and tax deadlines.

**Security and privacy**
- Mandatory two-factor authentication: authenticator app with recovery codes, and/or a code sent by e-mail.
- Four roles (owner, accountant, read-only administrator, sales), any number of accounts per role, and a
  per-user invoicing right. See [Security](#security).
- Sensitive fields encrypted at rest, an activity log, contact export and anonymisation (Algerian law 18-07).

**Administration**
- Backups from the interface: run, download, upload and restore, plus encrypted nightly archives with an
  optional off-site copy over SFTP.
- Demo data and a guarded data reset, a full data export, and invitations by a single-use link.
- A built-in user guide in French and English, with screenshots.
- An optional [API](docs/api.md) to give another program your clients, contacts, quotes, invoices,
  contracts and missions, and to let it prepare draft quotes, missions and invoices that you check and issue. Off by
  default, with one permission per kind of data; no tax identifier is sent.

## Screenshots

<p align="center">
  <img src="docs/images/dashboard-dark.png" alt="Folio dashboard in dark mode" width="49%">
  <img src="docs/images/pipeline-light.png" alt="Opportunity pipeline" width="49%">
</p>
<p align="center">
  <img src="docs/images/invoice-light.png" alt="An issued and paid invoice" width="49%">
  <img src="docs/images/dashboard-mobile.png" alt="The dashboard on a phone, with the floating tab bar" width="21%">
</p>

The screenshots show demonstration data only.

## Quick start

### Run it on a server

The server needs Docker Engine with the Compose plugin and a user in the `docker` group. It receives no source
code and no build tool: only the Docker image, three Compose files and an `.env` file, all written by
`install.sh`. Run this as the user that owns the installation (never as root) and replace `X.Y.Z` with the
version to install:

```bash
docker run --rm --entrypoint cat ghcr.io/lberrezoug/folio:X.Y.Z /opt/folio/install.sh > install.sh
bash install.sh
```

`install.sh` asks a few questions (domain, exposure behind a reverse proxy or on a
host port, backup alert address), then starts the containers. Then create the first account, which sets up
two-factor authentication at its first sign-in:

```bash
cd /data/apps/folio
docker compose exec web php artisan folio:create-owner
```

Installation and update are the same command. `install.sh` asks for the Docker network of your reverse proxy:
Folio works behind any reverse proxy that runs in Docker and provides HTTPS, or on a host port without one
(`standalone`). No particular proxy is required. [`docs/deployment.md`](docs/deployment.md) gives complete setups
for Caddy (the simplest) and BunkerWeb, the requirements for any other proxy, updates, rollback and backups.

### Develop it

Only Docker with Compose is needed: PHP, Composer, MariaDB and Mailpit run in containers, and nothing is
installed on your machine.

```bash
cp .env.example .env
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan folio:create-owner
```

The application listens on http://127.0.0.1:8080 and Mailpit on http://127.0.0.1:8025 (bound to localhost
only). On Linux, run the `app` service with your own UID through an untracked `compose.override.yml`
(`services: { app: { user: "<uid>:<gid>" } }`) so that `storage/` and `vendor/` stay writable. After changing the
theme or the Filament views, rebuild the assets in a throw-away container:

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app -e npm_config_cache=/tmp/.npm \
  node:22.12.0-alpine sh -c "npm ci && npm run build"
```

Quality checks, the same as in continuous integration:

```bash
docker compose exec app composer check          # Pint, Larastan, Pest, composer audit
docker compose exec app composer test:mariadb   # full suite on MariaDB, including concurrency tests
```

## Tech stack

| Layer | Choice |
| --- | --- |
| Application | PHP 8.4, Laravel 13, Filament 5 (Livewire), single panel under `/app` |
| Database | MariaDB 10.11 |
| Interface | Compiled Filament theme (Tailwind CSS 4, Vite), open-source fonts served locally |
| Documents | dompdf and mPDF; Twig in a sandbox for editable templates |
| Money | `brick/math` decimals everywhere, never floating point |
| Packages | spatie/laravel-settings, spatie/laravel-activitylog, spatie/laravel-backup, directorytree/imapengine |
| Runtime | One Docker image: nginx and PHP-FPM, read-only code, non-root user |
| Quality | Pest, Larastan (level 6), Pint, `composer audit`, GitHub Actions on MariaDB |

## Documentation

The user guide is built into Folio (user menu > Help, in French and English). Technical documentation:

| File | Content |
| --- | --- |
| [`docs/deployment.md`](docs/deployment.md) | Deployment with `install.sh`, reverse proxy, checks, updates, rollback |
| [`docs/security.md`](docs/security.md) | Every security measure, where it is implemented and how it is tested |
| [`docs/api.md`](docs/api.md) | Optional API, with its [OpenAPI file](docs/openapi.yaml) |
| [`docs/backup-restore.md`](docs/backup-restore.md) | Backup contents and restore procedures |
| [`docs/interface.md`](docs/interface.md) | Interface, theme and dashboard |
| [`docs/translations.md`](docs/translations.md) | Adding or maintaining a language |
| [`docs/sales-kit.md`](docs/sales-kit.md) | Client journey and the texts of quotes, invoices, contracts and reminders |
| [`docs/specification.md`](docs/specification.md) | Functional specification |

## Security

Folio holds personal and financial data, so security is built in rather than configured:

- **Access**: no public page and no self-registration. Two-factor authentication is mandatory for every
  account. Progressive lockout after failed sign-ins, Argon2id passwords, encrypted sessions. New users are
  invited by a single-use, signed link valid for 48 hours. The optional API is off until the owner
  turns it on, and then requires a token with explicit permissions and an expiry.
- **Permissions**: one table of rights for the four roles, enforced by policies on every page, action and
  dashboard widget. Sensitive actions ask for the password again.
- **Data**: tax IDs, bank details, contact e-mails and phones, and notes are encrypted at rest; contacts are
  found through a blind index. The activity log never stores encrypted values.
- **Records**: issued invoices, credit notes, payments and signed documents cannot be edited or deleted.
- **Templates and files**: user-written templates run in a Twig sandbox with an allow-list; uploads are
  restricted by type and size, renamed, stored on a private disk and served through authenticated routes.
- **HTTP**: strict Content-Security-Policy with a per-request nonce, no external source, and the usual
  hardening headers. CSV exports are protected against formula injection.
- **Runtime**: read-only code, non-root containers without Linux capabilities.

The full list, with the code and the test behind each measure, is in [`docs/security.md`](docs/security.md).
To report a vulnerability, read [`SECURITY.md`](SECURITY.md); please do not open a public issue.

## Roadmap

- Arabic interface (right-to-left is already supported by the layout).
- Passkeys as a second factor, next to the authenticator app.
- Micro-import (ANAE domain 080000): goods, stock and customs documents.
- Freeze the issuer identity on each issued invoice.

## How it is built

Folio is **vibe coded with Claude** (Anthropic). A human owner sets the goals and takes every product and
security decision; Claude writes the code, the tests and the documentation, one small step at a time. This is
not a shortcut around quality: every change goes through the Pest test suite (more than 1,800 tests, including
concurrency tests on MariaDB), static analysis (Larastan level 6), code style (Pint), `composer audit`, and a
security review before each pull request and release. If you read the code, judge it on those checks and
report anything that falls short.

## Contributing

Issues are welcome (pull requests are reserved for invited collaborators); please read [`CONTRIBUTING.md`](CONTRIBUTING.md) first. Everything that
goes to GitHub (code, comments, documentation, commit messages) is in English; the interface and the built-in
guide are in French and English.

## License

Folio is released under the [MIT License](LICENSE).
