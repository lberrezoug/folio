# API

Version 1, under `/api/v1`. It is meant to build another program, or a whole platform, on
top of Folio: read companies, contacts, contracts, missions, tasks, quotes, invoices, payments and credit
notes and, with separate permissions, create and change companies, contacts and missions and prepare drafts. Issuing, sending,
accepting, collecting and deleting each need their own permission; without it, a person does it in Folio. The API
deletes nothing but missions and tasks, and never changes an issued document. The machine readable description is [`openapi.yaml`](openapi.yaml).

## Turn it on

The API is **off by default** and then answers 404 on every path. The owner turns it on and creates
tokens in **Settings > API** (the password is asked again for both).

A token is revoked when the owner who created it is disabled or loses the role. It has a name, permissions, an expiry (90 days by default, 365 at most) and optionally a list
of IP addresses or ranges. Its value is shown once; Folio stores only its SHA-256 fingerprint.

## Calling it

Send the token in the `Authorization` header, never in the URL. The examples use a placeholder.

```bash
export FOLIO_URL=https://folio.example.com
export FOLIO_TOKEN=folio_REPLACE_WITH_YOUR_TOKEN

curl -sS -H "Authorization: Bearer $FOLIO_TOKEN" "$FOLIO_URL/api/v1/status"
```

```json
{
  "data": {
    "api_version": "v1",
    "server_time": "2026-12-09T10:15:00+01:00",
    "dataset_id": "0f8c1c9e-0000-4000-8000-000000000000",
    "permissions": ["companies:read"],
    "token_expires_at": "2027-03-09T10:00:00+01:00",
    "client_ip": "203.0.113.7"
  }
}
```

| GET | Permission |
| --- | --- |
| `/api/v1/status` | any valid token |
| `/api/v1/companies` | `companies:read` |
| `/api/v1/companies/{id}` | `companies:read` |
| `/api/v1/companies/{id}/details` | `companies:details` |
| `/api/v1/companies/{id}/contacts` | `contacts:read` |
| `/api/v1/contacts` | `contacts:read` |
| `/api/v1/contacts/{id}/details` | `contacts:details` |
| `/api/v1/contracts` | `engagements:read` |
| `/api/v1/contracts/{id}` | `contracts:read` |
| `/api/v1/missions`, `/api/v1/missions/{id}` | `engagements:read` |
| `/api/v1/missions/{id}/details` | `missions:details` |
| `/api/v1/missions/{id}/tasks` | `tasks:read` |
| `/api/v1/quotes`, `/api/v1/quotes/{id}` | `quotes:read` |
| `/api/v1/invoices`, `/api/v1/invoices/{id}` | `invoices:read` |
| `/api/v1/payments`, `/api/v1/credit-notes` | `payments:read` |
| `/api/v1/quotes/{id}/pdf`, `/api/v1/invoices/{id}/pdf` | `documents:read` |
| `/api/v1/deletions` | any valid token; removed companies, plus the types its permissions cover |

| Write | Permission |
| --- | --- |
| `POST /api/v1/companies`, `PATCH /api/v1/companies/{id}` | `companies:write` |
| `POST /api/v1/companies/{id}/contacts`, `PATCH /api/v1/contacts/{id}` | `contacts:write` |
| `POST /api/v1/contracts`, `PATCH /api/v1/contracts/{id}` | `contracts:write` |
| `POST /api/v1/quotes` | `drafts:write` |
| `POST /api/v1/quotes/{id}/mission` | `drafts:write` |
| `POST /api/v1/missions`, `PATCH /api/v1/missions/{id}` | `missions:write` |
| `POST /api/v1/missions/{id}/tasks`, `PATCH /api/v1/missions/{id}/tasks` | `tasks:write` |
| `PATCH /api/v1/tasks/{id}` | `tasks:write`; with `drafts:write` alone, the state of the tasks of a mission prepared through the API |
| `POST /api/v1/invoices` | `invoices:write` |
| `POST /api/v1/quotes/{id}/deposit-invoice` | `invoices:write` |
| `POST /api/v1/quotes/{id}/balance-invoice` | `invoices:write` |

| Final action | Permission |
| --- | --- |
| `POST /api/v1/quotes/{id}/issue`, `POST /api/v1/quotes/{id}/refuse` | `quotes:issue` |
| `POST /api/v1/quotes/{id}/send` | `quotes:send` |
| `POST /api/v1/quotes/{id}/accept` | `quotes:accept` |
| `POST /api/v1/invoices/{id}/issue` | `invoices:issue` |
| `POST /api/v1/invoices/{id}/payments` | `payments:write` |
| `DELETE /api/v1/missions/{id}` | `missions:delete` |
| `DELETE /api/v1/tasks/{id}` | `tasks:delete` |

No permission includes another: a program that writes and reads back needs both.

## Fields

Identifiers are UUIDs that do not change. Times are ISO 8601 with their offset, dates `YYYY-MM-DD`.
Every field below is always present and may be `null` when Folio has no value. Nothing else is sent:
no note, attached file, reason of a cancelled payment or user account. Tax identifiers, addresses, phones and amounts
each need the permission of the route that returns them. Titles are sent as typed.

| Record | Fields |
| --- | --- |
| company | `id`, `legal_name`, `locale`, `external_reference`, `url`, `revision`, `created_at`, `updated_at` |
| company details | the same, plus `legal_form`, `address`, `nif`, `rc`, `nis` |
| contact | `id`, `company_id`, `first_name`, `last_name`, `job_title`, `email`, `anonymized_at`, `external_reference`, `url`, `revision`, `created_at`, `updated_at` |
| contact details | the same, plus `phone`, `is_signatory`, `is_billing_contact`, `locale` (`null`: the language of the company) |
| contract | `id`, `company_id`, `type` (`contract`, `addendum`, `nda`), `reference`, `title`, `status` (`issued`, `signed`, `cancelled`), `issued_on`, `signed_on`, `starts_on`, `ends_on`, `external_reference`, `url`, `revision`, `created_at`, `updated_at` |
| contract, one | the same, plus `contact_id`, `quote_id`, `parent_id`, `currency`, `amount`; `status` may be `draft` |
| mission | `id`, `company_id`, `title`, `status` (`planned`, `in_progress`, `delivered`, `closed`, `cancelled`), `starts_on`, `planned_end_on`, `ended_on`, `external_reference`, `url`, `revision`, `created_at`, `updated_at` |
| mission details | the same, plus `contact_id`, `quote_id`, `contract_id`, `currency`, `daily_rate` and `time_minutes`, the time recorded on it |
| task | `id`, `mission_id`, `title`, `status` (`todo`, `doing`, `done`), `due_on`, `done_on`, `external_reference`, `created_at`, `updated_at` |
| quote | `id`, `company_id`, `subject`, `status` (`draft`, `sent`, `accepted`, `refused`, `expired`), `contact_id`, `number`, `issued_on`, `valid_until`, `accepted_at`, `currency`, `total`, `external_reference`, `url`, `mission` (`null`, or its `id` and `state`: `prepared`, `created`), `created_at`, `updated_at` |
| invoice | `id`, `company_id`, `quote_id`, `type` (`standard`, `deposit`, `balance`, `time_materials`), `subject`, `status` (`draft`, `issued`, `partially_paid`, `paid`, `overdue`, `cancelled`), `contact_id`, `mission_id`, `number`, `issued_on`, `due_on`, `currency`, `total`, `paid_total`, `credited_total`, `remaining`, `external_reference`, `url`, `created_at`, `updated_at` |
| payment | `id`, `invoice_id`, `paid_on`, `currency`, `amount`, `method` (`transfer`, `cheque`, `cash`), `reference`, `external_reference`, `cancelled_at`, `created_at`, `updated_at` |
| credit note | `id`, `invoice_id`, `number`, `issued_on`, `reason`, `currency`, `amount`, `created_at`, `updated_at` |
| deletion | `type` (`company`, `contact`, `contract`, `mission`, `task`, `quote`, `invoice`), `id`, `reason` (`deleted`, `withdrawn`), `removed_at` |

`/quotes/{id}` and `/invoices/{id}` add `lines`: `description`, `quantity`, `unit`, `unit_price` (`null` while it
is missing), `total` and, for an invoice, `deducted_invoice_id` (the deposit taken off by a negative line).
Amounts are strings with two decimals (`"1500.00"`), in `currency`: always `DZD`. `remaining` is `total` minus
`paid_total` and `credited_total`. An invoice moves to `overdue` during the night after its due date.

A payment entered by mistake is cancelled, never deleted: it stays listed with `cancelled_at` and no longer counts
in the invoice. Payments and credit notes are never in `/deletions`.

The list of contracts leaves drafts out; draft quotes and invoices are listed. Proformas are not part of the API. `url` is the page
of the record in Folio, for a signed-in user. `external_reference` is the one given by the program
that created the record, `null` for a record created in Folio.

## Which companies

A company is shared when its **Sharing with the API** field says "Always", or says "Automatic"
(default) and the company is a client: issued invoice, accepted quote, signed contract other than a
non-disclosure agreement, or mission that is not cancelled. Contacts, contracts, missions, tasks, quotes and invoices follow their company.

A company that is not a client yet is therefore not shared by default: to let a program prepare a
first quote for it, choose "Always". A company created by the API is on "Always" from the start.

**Share every company** (Settings > API, owner, password) shares the companies on "Automatic" before they become
clients. "Never" still wins. Turning it off withdraws those that are not clients: they appear in `/deletions`.

Once a company has become a client it stays one, even if the mission is later cancelled or deleted
or the contract cancelled. To stop sharing it, choose "Never".

## Lists

```bash
curl -sS -H "Authorization: Bearer $FOLIO_TOKEN" \
  "$FOLIO_URL/api/v1/companies?per_page=100&updated_since=2026-12-01T00:00:00%2B01:00"
```

```json
{
  "data": [
    {
      "id": "7b0c2f0a-0000-4000-8000-000000000000",
      "legal_name": "Example Company",
      "locale": "fr",
      "external_reference": null,
      "url": "https://folio.example.com/app/companies/1",
      "revision": "0123456789abcdef0123456789abcdef",
      "created_at": "2026-11-20T09:00:00+01:00",
      "updated_at": "2026-12-02T14:30:00+01:00"
    }
  ],
  "meta": { "per_page": 100, "next_cursor": null }
}
```

- `per_page`: 1 to 200, 50 by default. Pass `meta.next_cursor` as `cursor` until it is `null`.
- `updated_since`: a date, or a date and time with its offset (encode `+` as `%2B`). Records
  changed at or after it, plus all records of a company that started being shared since then.
  On `/deletions` it filters `removed_at`.
- `invoice_id` on `/payments` and `/credit-notes`: those of one invoice.

## Companies, contacts and contracts

`POST` creates, `PATCH` changes. Both answer with `id`, `external_reference`, `url`, `revision`,
`created_at` and `updated_at`.
Creations take an `external_reference` and can be repeated safely, as explained below.

| Record | Fields |
| --- | --- |
| company | `legal_name` (required), `legal_form` (`sarl`, `eurl`, `spa`, `snc`, `scs`, `ei`, `ae`, `public`, `association`, `other`), `address` (500 characters, line breaks allowed), `nif` (15 to 20 digits), `rc` and `nis` (50), `locale` |
| contact | `last_name` (required, 100), `first_name` (100), `job_title` (150), `email`, `phone` (30), `is_signatory`, `is_billing_contact`, `locale` |
| contract | on creation only: `type`, `company_id`, `contact_id`, `quote_id` (an issued quote), `parent_id` (for an addendum); then `title` (required), `starts_on`, `ends_on`, `amount` |

`PATCH` changes the fields you send and leaves the others alone; `null` clears an optional field. It works on every
shared company and its contacts, whoever created them, and on contracts that are still drafts.

**No lost change.** `PATCH` requires `revision`: the value you last read or received for this record. It differs as
soon as one of the fields above changes. If someone changed the record since, the answer is 409 `changed_since` and nothing is written: read it again, then decide.

```bash
curl -sS -X PATCH -H "Authorization: Bearer $FOLIO_TOKEN" -H "Content-Type: application/json" \
  "$FOLIO_URL/api/v1/companies/7b0c2f0a-0000-4000-8000-000000000000" \
  -d '{"revision": "0123456789abcdef0123456789abcdef", "address": "1 Example Street, Algiers"}'
```

- The notes of a company, its sharing choice and the company of a contact cannot be written.
- An anonymised contact cannot be filled in again.
- An issued invoice keeps the client details it was issued with.
- The document of a contract is attached in Folio, where the contract is then issued. Without `amount`, a contract
  takes the total of its quote.

## Preparing drafts

Send a JSON object with `Content-Type: application/json`, at most 512 KB. Unknown fields are refused.
Texts are plain text: no control character, and no template mark (`{{`, `{%`, `{#`).

```bash
curl -sS -X POST -H "Authorization: Bearer $FOLIO_TOKEN" -H "Content-Type: application/json" \
  "$FOLIO_URL/api/v1/quotes" -d '{
    "company_id": "7b0c2f0a-0000-4000-8000-000000000000",
    "subject": "Example service",
    "external_reference": "EXAMPLE-1",
    "lines": [
      {"label": "First item", "description": "Details", "quantity": "2", "unit": "day", "unit_price": "1500.00"},
      {"label": "Second item", "quantity": "1", "unit": "flat"}
    ]
  }'
```

| Field | Rule |
| --- | --- |
| `company_id` | a shared company |
| `contact_id` | optional, a contact of this company |
| `subject` | one line, 255 characters |
| `external_reference` | 1 to 100 characters among letters, digits and `. _ : / -`; capitals matter |
| `lines` | 1 to 100 |
| `label` | one line, 255 characters |
| `description` | optional, 2000 characters, line breaks allowed; printed under the label |
| `quantity` | string, more than 0, 2 decimals at most |
| `unit` | `flat`, `day`, `month`, `hour`, `session`, `unit` |
| `unit_price` | optional string in Algerian dinars, 2 decimals at most, not negative |

Numbers are strings (`"1500.00"`) so that no program rounds them. Folio computes the totals and does
not return them. A line without a price is completed in Folio: until then the quote can be neither
issued nor sent.

`POST /quotes/{id}/mission` describes the mission of a quote, created in Folio or through the API:
`title` (255 characters), `external_reference`, `tasks` (1 to 100 titles of 255 characters).

- The mission and its tasks are created **when the quote is accepted**. Until then `state` is
  `prepared`. The `id` of the mission and of its tasks do not change at that moment.
- On a quote already accepted, the mission is created at once.
- If a mission was created by hand on the quote in the meantime, the preparation keeps waiting: the
  user creates the mission, or deletes the preparation, on the page of the quote.
- One prepared mission per quote; none on a refused quote.

### Missions

With `missions:write`, a program creates missions and changes those of every shared company, whoever created them.

`POST /missions` takes `external_reference`, `company_id`, `quote_id` or `contract_id` or both, and optionally
`contact_id`, `title`, `starts_on`, `planned_end_on` and `daily_rate` (string, more than 0).

- Same rules as in Folio: the quote and the contract belong to the company, and the contract is not an addendum. Without
  a `title`, the mission takes the subject of the quote or the title of the contract; without a `daily_rate`, the price of
  the first line of the quote in days.
- Creating a mission makes the company a client.
- To describe a mission before its quote is accepted, use `POST /quotes/{id}/mission` instead.

`PATCH /missions/{id}` takes the `revision` last read and the fields to change: `title`, `status` (`planned`,
`in_progress`, `delivered`, `closed`, `cancelled`), `starts_on`, `planned_end_on`, `ended_on`, `daily_rate`. `null` clears a date
or the rate. 409 `changed_since` if someone changed the mission since.

`DELETE /missions/{id}?revision=...` deletes the mission **with its tasks, checklists and recorded time**; the answer gives
`deleted_minutes`. Read `time_minutes` in the details first. 409 if the mission holds a time sheet, an intervention report,
an acceptance report, a mission sheet or an invoice: set its `status` to `cancelled` instead.

### Tasks

With `tasks:write`, a program adds tasks to any mission of a shared company and changes any of its tasks, written in
Folio or by the API.

```bash
curl -sS -X POST -H "Authorization: Bearer $FOLIO_TOKEN" -H "Content-Type: application/json" \
  "$FOLIO_URL/api/v1/missions/7b0c2f0a-0000-4000-8000-000000000000/tasks" \
  -d '{"tasks": [{"title": "Check the backups", "external_reference": "TASK-1"}]}'
```

`POST /missions/{id}/tasks` takes 1 to 100 tasks, each with a `title` (255 characters) and an `external_reference`. The
answer lists the tasks sent, in the same order, with `id`, `title`, `external_reference` and `status`.

- All the new tasks are added, or none. 201 when at least one was added, otherwise 200.
- A task reference is unique **within its mission**, unlike the other references. One already known returns the
  existing task, unchanged.
- If that task was deleted in Folio, it comes back with `status` `deleted` and a `null` title, and is not added again;
  the other tasks of the request are handled normally. To add it again, use a new reference.
- It also works on a mission still `prepared`, with the `id` given by `POST /quotes/{id}/mission`: the tasks are created
  with the mission. The quote is not changed.
- 409 when there is something to add and the mission is closed or cancelled, or its quote refused.

`PATCH /tasks/{id}` changes the fields you send: `title`, `status` (`todo`, `doing`, `done`), `due_on` and `done_on`;
`null` clears a date. A task that becomes `done` without `done_on` takes the date of the day; one that is not `done` has no `done_on`.
409 on a mission closed, cancelled or still `prepared`.

`PATCH /missions/{id}/tasks` puts the tasks in order: `{"tasks": ["<id>", "<id>"]}`, with every task of the mission once.
409 `changed_since` if the list does not match the tasks of the mission: read them again.

`DELETE /tasks/{id}` (`tasks:delete`) deletes a task, whoever wrote it. The time recorded on it stays on the mission. 409 on
a mission closed or cancelled.

A token with `drafts:write` and not `tasks:write` can only send `status`, for the tasks of a mission prepared through
the API.

### Invoices

`POST /invoices` creates a plain draft invoice. It takes the same fields as a quote.

`POST /quotes/{id}/deposit-invoice` and `POST /quotes/{id}/balance-invoice` create a draft from an **accepted**
quote. Folio computes the amounts and deducts the deposits already issued. They take `external_reference`; the
deposit also takes `percent`, a whole number from 1 to 99 (by default the rate set in Folio).

- One balance invoice per quote, and none while a deposit invoice of the quote is still a draft.
- No deposit once the balance is issued.
- A draft has no number until it is issued, by a person or with `invoices:issue`; it then never changes again.
- Payment terms are those set in Folio.

### Answers and repeated requests

A creation answers with the record without its amounts, and an issued invoice only as `issued` or `cancelled`:
read `/quotes/{id}` or `/invoices/{id}`, with their own permission, to get everything.

**Repeated requests are safe.** A reference identifies one quote (and, separately, one mission, one invoice, one company, one contact, one contract) in the
whole of Folio, whatever the token; a task reference identifies one task of its mission. The first request answers 201; the same reference again answers 200
with the existing record, unchanged even if the content sent differs. If the record was deleted in
Folio, the answer is 410: use a new reference to create it again.

Records created this way show the name of the token in Folio, and each write is in the activity log.

## Final actions

These cannot be taken back: a number is never reused, and an issued invoice is corrected only by a credit note,
made in Folio. A deleted mission or task does not come back either: repeating the request answers 404.

```bash
curl -sS -X POST -H "Authorization: Bearer $FOLIO_TOKEN" -H "Content-Type: application/json" \
  "$FOLIO_URL/api/v1/invoices/7b0c2f0a-0000-4000-8000-000000000000/issue" -d '{"expected_total": "3000.00"}'

curl -sS -X POST -H "Authorization: Bearer $FOLIO_TOKEN" -F "file=@signed-quote.pdf" \
  "$FOLIO_URL/api/v1/quotes/7b0c2f0a-0000-4000-8000-000000000000/accept"
```

| Action | Body | Notes |
| --- | --- | --- |
| issue a quote or an invoice | `expected_total` | 409 `total_mismatch` if Folio computes another total: nothing is issued, no number is used. For a balance, the total is the one after the latest deposits |
| refuse a quote | `{}` | an issued quote waiting for its answer |
| send a quote | `external_reference`, `expected_total` | to the contact of the quote only, with the template of Folio. A draft is issued on the way. A new reference sends it again |
| accept a quote | `multipart/form-data`, one field `file` | PDF, PNG or JPEG, 10 MB at most: the signed quote. Its prepared mission is created. An expired quote can still be accepted |
| record a payment | `external_reference`, `paid_on`, `amount`, `method`, `reference` (optional) | on an issued invoice, never more than what remains, never in the future |

- The answer gives the record with its number and dates, not its amounts.
- Repeating is safe: an issued, refused or accepted document is returned as it is, and a known reference is not
  sent or recorded twice.
- **Daily limit**: 50 final actions per token and per day, changed by the owner in Settings > API. Beyond it, 429
  `daily_limit` until midnight, and every owner receives an e-mail. Repeated and refused requests do not count.
- An invoice cannot be sent by e-mail: download its PDF.

`GET /quotes/{id}/pdf` and `GET /invoices/{id}/pdf` return `application/pdf`. A draft carries its watermark.

## Keeping a copy up to date

1. Call `/status` and keep `dataset_id` and `server_time`.
2. If `dataset_id` differs from the one you stored, the data was restored or reset: read everything
   again and drop what you no longer receive.
3. Otherwise read each list with `updated_since` set to the previous `server_time`, minus a few
   minutes of overlap. Writes are idempotent on `id`.
4. Read `/deletions` the same way and remove those records. A removed company takes its contacts,
   contracts, missions, quotes and invoices with it, and a removed mission its tasks: they are not listed one by one.
5. A contact with `anonymized_at` set has lost its name and address: erase yours too.

## Errors

JSON, in English: `{"error": {"code": "...", "message": "..."}}`.

| Status | `code` | When |
| --- | --- | --- |
| 401 | `unauthenticated` | Missing, unknown, expired or revoked token, or its owner is disabled or no longer owner |
| 403 | `ip_not_allowed` | Address outside the token's list |
| 403 | `missing_permission` | The token lacks the permission of the route |
| 404 | `not_found` | API off, unknown path or method, record unknown or not shared |
| 409 | `reference_conflict` | Reference already used for another record (other company, other quote, other type of invoice) |
| 409 | `total_mismatch` | Folio computes another total than `expected_total`; nothing was done |
| 409 | `changed_since` | The record changed since the `revision` sent |
| 409 | `invalid_state` | Quote refused, mission already prepared, mission not created yet, closed or cancelled, or not prepared through the API for a token without `tasks:write`, mission with a report or an invoice to delete, contact of the quote moved to another company, quote not accepted, balance invoice already there, deposit invoice still a draft, contract no longer a draft, contact anonymised, price missing, payment over what remains, no contact or e-mail account to send with, template marks in the texts of a quote to send |
| 410 | `draft_deleted` | The record created with this reference was deleted in Folio |
| 413 | `payload_too_large` | Body over 512 KB, file over 10 MB |
| 415 | `unsupported_media_type` | Body not sent as JSON (or as `multipart/form-data` for a signed quote) |
| 422 | `invalid_parameter` | Bad query parameter or field; the message names it |
| 429 | `too_many_requests` | 60 requests a minute per token, of which 20 writes, or more than 10 refused attempts a minute from one address (valid tokens are not held back). See `Retry-After` |
| 429 | `daily_limit` | The token has used its final actions of the day. See `Retry-After` |
| 503 | `storage_unavailable` | The signed quote could not be stored: try again |
| 503 | - | Maintenance (update, restore) |

## Security

- No session or cookie: signing in to the panel opens nothing here, and a token opens nothing in
  the panel.
- No CORS header (the API is meant for server programs); responses are `Cache-Control: no-store`.
- IP restrictions use the client address given by a **trusted** reverse proxy (`TRUSTED_PROXIES`).
  Check with `client_ip` of `/status`: if it shows the proxy, fix the setting.
- A token works only while its fingerprint is both in the database and in
  `storage/app/api/token-seals.json`, which backups do not contain. No restore brings a revoked
  token back; on a new server, create new tokens. A restore or a data reset made in Folio also
  destroys the tokens and turns the API off. After a database loaded by hand, run
  `php artisan folio:api:reset`.
- The activity log records creation, revocation, each write and, once a day per token, use: never
  the token or an address.
- Give the write permissions only to a program that needs them. A stolen `drafts:write`, `contracts:write` or
  `invoices:write` token can fill Folio with drafts. A stolen `companies:write` or `contacts:write` token can also
  spoil existing records: the activity log names the token and the fields changed, a backup has the old values.
- A stolen token with a final permission can issue real invoices or write to your clients, up to the daily limit.
  Give these permissions one by one, restrict the token to the address of the program, and keep the limit low.
- A stolen `missions:delete` token can erase recorded time, up to the daily limit: only a backup has it.
- An address changed by the API is used on the next documents: check the client before you issue.
- `quotes:read` and `invoices:read` show your prices and who has not paid: give them with the same care.

## Personal data

The program reading the API receives personal data (contact names, e-mail addresses
and phones, tax identifiers and invoices of clients who are individuals).
The organisation running Folio must record it as a recipient in its processing register, with the
purpose and the retention, and check the rules on transfers if the data leaves the country
(Algerian law 18-07).
