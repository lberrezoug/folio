# Changelog

All notable changes are listed here, newest first. Versions follow [Semantic Versioning](https://semver.org/).
Each version is also published as a GitHub release and as a Docker image
(`ghcr.io/lberrezoug/folio:<version>`).

## 1.23.0

- API: missions can be read in full (`missions:details`), created from a quote or a contract and changed
  (`missions:write`), and deleted (`missions:delete`), under the same rules as in Folio. Existing tokens do not get these
  permissions.
- API: tasks can be deleted (`tasks:delete`) and put in order (`tasks:write`). Deletions count against the daily limit.
- API: missions return a `revision`, and the list of deletions also names the deleted tasks.
- Missions: before a deletion, Folio says how much recorded time will be erased. A mission that cannot be deleted says why
  instead of failing.
- Documentation: a proxy such as BunkerWeb must also let `DELETE` through.
- Security: mPDF 8.4.0 and openspout 4.33.3 close published vulnerabilities. A text printed in a commercial proposal could
  make the server call another address.

## 1.22.0

- API: issue, refuse, send and accept quotes, issue invoices, record payments, each with its own permission. The
  expected total is required to issue, a repeated request does nothing twice, and a daily limit per token (50 by
  default, Settings > API) warns the owners when it is reached.
- API: PDF of quotes and invoices (`documents:read`).
- Payments recorded by the API show the name of the token.
- Documentation: settings of a proxy such as BunkerWeb for the API.
- Security: openspout updated to a version without known vulnerabilities.

## 1.21.0

- API: a program holding the new `tasks:write` permission can add tasks to any mission of a shared company, prepared
  ones included, and change the title, state and dates of any task, whoever wrote it. Existing tokens do not get it.
- API: tasks return the `external_reference` given by the program that added them.
- Tasks added by the API show the name of the token.

## 1.20.1

- Fix: the scheduler container kept one finished process more every minute until it was restarted. The update recreates
  the container, which clears those already there.

## 1.20.0

- API: companies and contacts can be created and changed (`companies:write`, `contacts:write`), and draft contracts
  prepared (`contracts:write`). A change made in Folio since the last read is never overwritten.
- API: new read permissions for the details of companies (address, tax identifiers), of contacts (phone) and of
  contracts (amount), and for payments and credit notes. Existing tokens do not get them.
- API: quotes and invoices accept and return a contact.
- Settings > API: "Share every company", off by default, shares prospects too.
- Quotes, proformas and invoices: picking a service of the catalogue fills in its description under its name, in the
  client's language.
- Missions: the services of the linked quote are shown on the mission, without their prices.
- Quote and invoice pages: line breaks of a line are kept, and its labels are translated on a phone.
- Security: Livewire 4.4.14 closes a critical vulnerability of the interface (remote code execution). Update without
  delay. carbon, commonmark, eloquent-power-joins, email-validator, html5, openspout, php-generator and nette/utils are
  updated too.

## 1.19.0

- API: a program holding the new `drafts:write` permission can create draft quotes, prepare their mission
  and tasks, and change the state of those tasks. Nothing is issued, sent or accepted by the API.
- API: draft invoices with the new `invoices:write` permission: plain, or deposit and balance of an accepted
  quote. The number is still assigned when a person issues the invoice.
- API: quotes (`quotes:read`), invoices with their payment state (`invoices:read`) and mission tasks
  (`tasks:read`) can be read, with their amounts and lines. Existing tokens do not get these permissions.
- A mission prepared through the API is created when its quote is accepted.
- A line of a draft quote or invoice may wait for its price; the document cannot be issued or sent until it
  has one.
- Records created by the API show the name of the token.
- Fix: with the glass style, a calendar or a list opened at the bottom of a form was hidden behind its buttons.
- Security: packages with published advisories updated, Twig (sandbox of the editable templates) and Symfony included.

## 1.18.0

- Optional read-only API (`/api/v1`) to give another program the clients, contacts, contracts and missions:
  off by default, tokens with permissions, expiry and IP restriction, managed in Settings > API (owner).
  See `docs/api.md`.
- Companies have a "Sharing with the API" field (owner): automatic (clients only), always or never.
- Restoring a backup or resetting the data destroys the API tokens and turns the API off.
- New command `folio:api:reset`, to run after loading a database by hand.

## 1.17.0

- Inbound requests: "Check now" button, and a notice when the mailbox is not read.
- Templates can be deleted; a template documents were made from is kept.
- Help: what to check when no request arrives.

## 1.16.0

- Document layouts: styles renamed Default and Variant 1 to 3; the Default style is used when no layout is chosen.
- Document header: choose which identity information is printed (activity, address, phone, e-mail, website),
  reword the labels, edit the name shown on the first line, logo and identity block aligned.
- Identity text size and spacing options (smaller values by default).
- Stamp and signature image (transparent PNG), printed where each layout says and available as an element
  of the free style.
- "About" window in the user menu: version, repository, license, author and website.
- Help rewritten as a setup guide (identity, e-mail, users and security), with screenshots.
- `install.sh` asks for the Docker network of the reverse proxy; the deployment guide describes the
  requirements and gives Caddy and BunkerWeb examples.
- Contacts can be found by first name in the global search.
- Payment terms wording on invoices and quotes.

## 1.15.0

- Document layouts and reverse proxy support described in the README.
- Menu sections open by default.

## 1.14.0

- Help refreshed against the current screens, five missing topics written.
- Demo data with local first names.

## 1.13.0

- Four roles with an access matrix, several accounts per role, and an invoicing right.
- Second factor by e-mail code with a reset by the owner.
- Read-only accounts are told so at the top of every page.
- Owner-only personal data export and erasure; scoped activity log.
- Mission documents: structured meeting minutes, intervention reports with materials and attachments.
