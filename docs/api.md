# Read-only API

Version 1, under `/api/v1`. It lets another program read companies, contacts, contracts and
missions from Folio. Folio stays the reference: the API has no write operation. The machine
readable description is [`openapi.yaml`](openapi.yaml).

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
| `/api/v1/companies/{id}/contacts` | `contacts:read` |
| `/api/v1/contacts` | `contacts:read` |
| `/api/v1/contracts` | `engagements:read` |
| `/api/v1/missions` | `engagements:read` |
| `/api/v1/deletions` | any valid token; removed companies, plus the types its permissions cover |

## Fields

Identifiers are UUIDs that do not change. Times are ISO 8601 with their offset, dates `YYYY-MM-DD`.
Every field below is always present and may be `null` when Folio has no value. Nothing else is sent:
no tax identifier, address, phone, note, amount, invoice, quote, payment, file or user account.
Titles are sent as typed.

| Record | Fields |
| --- | --- |
| company | `id`, `legal_name`, `locale`, `created_at`, `updated_at` |
| contact | `id`, `company_id`, `first_name`, `last_name`, `job_title`, `email`, `anonymized_at`, `created_at`, `updated_at` |
| contract | `id`, `company_id`, `type` (`contract`, `addendum`, `nda`), `reference`, `title`, `status` (`issued`, `signed`, `cancelled`), `issued_on`, `signed_on`, `starts_on`, `ends_on`, `created_at`, `updated_at` |
| mission | `id`, `company_id`, `title`, `status` (`planned`, `in_progress`, `delivered`, `closed`, `cancelled`), `starts_on`, `planned_end_on`, `ended_on`, `created_at`, `updated_at` |
| deletion | `type` (`company`, `contact`, `contract`, `mission`), `id`, `reason` (`deleted`, `withdrawn`), `removed_at` |

Draft contracts are not sent. Missions have no reference number: use their `id`.

## Which companies

A company is shared when its **Sharing with the API** field says "Always", or says "Automatic"
(default) and the company is a client: issued invoice, accepted quote, signed contract other than a
non-disclosure agreement, or mission that is not cancelled. Contacts, contracts and missions follow their company.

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

## Keeping a copy up to date

1. Call `/status` and keep `dataset_id` and `server_time`.
2. If `dataset_id` differs from the one you stored, the data was restored or reset: read everything
   again and drop what you no longer receive.
3. Otherwise read each list with `updated_since` set to the previous `server_time`, minus a few
   minutes of overlap. Writes are idempotent on `id`.
4. Read `/deletions` the same way and remove those records. A removed company takes its contacts,
   contracts and missions with it: they are not listed one by one.
5. A contact with `anonymized_at` set has lost its name and address: erase yours too.

## Errors

JSON, in English: `{"error": {"code": "...", "message": "..."}}`.

| Status | `code` | When |
| --- | --- | --- |
| 401 | `unauthenticated` | Missing, unknown, expired or revoked token, or its owner is disabled or no longer owner |
| 403 | `ip_not_allowed` | Address outside the token's list |
| 403 | `missing_permission` | The token lacks the permission of the route |
| 404 | `not_found` | API off, unknown path, other method than GET, record not shared |
| 422 | `invalid_parameter` | Bad `updated_since`, `per_page` or `cursor` |
| 429 | `too_many_requests` | 60 requests a minute per token, or more than 10 refused attempts a minute from one address (valid tokens are not held back). See `Retry-After` |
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
- The activity log records creation, revocation and, once a day per token, use: never the token or
  an address.

## Personal data

The program reading the API receives personal data (contact names and business e-mail addresses).
The organisation running Folio must record it as a recipient in its processing register, with the
purpose and the retention, and check the rules on transfers if the data leaves the country
(Algerian law 18-07).
