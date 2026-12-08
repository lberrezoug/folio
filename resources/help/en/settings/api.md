**What it is for**

The API lets another program read your clients, so that you do not type them twice. Folio stays
the reference: the other program reads, it never changes anything.

**Steps**

*Turn it on and create a token*

Open **Settings -> API** (owner only).

1. **Turn the API on** (your password is asked). It is off until you do.
2. **New token**: a name, the permissions the program really needs, an expiry (90 days unless you
   choose otherwise, a year at most) and, if you know them, the IP addresses it calls from.
3. Copy the token and paste it into the other program. It is shown **once**. If you lose it,
   revoke it and create another one.

The list shows the last use of each token. **Revoke** stops one at once. A token is also revoked
for good if the account that created it is disabled or is no longer an owner.

*What is sent*

| Permission | Sent |
| --- | --- |
| Companies | company name, language, creation and change dates |
| Contacts | first and last name, job title, main e-mail address |
| Contracts and missions | reference (contracts), title, status, dates, company; draft contracts are not sent |

Never sent: tax identifiers (NIF, RC, NIS), addresses, phone numbers, notes, amounts, quotes,
invoices, payments, files, user accounts, inbound requests. Take care with titles: an amount typed
into a contract or mission title is sent with it.

*Which companies*

Clients only: a company is shared from its first issued invoice, accepted quote, signed contract
(a non-disclosure agreement does not count) or mission. Each company file has a **Sharing with the
API** field: Automatic, Always or Never.
Once a client, a company stays shared even if the mission or contract is later cancelled: choose
Never to stop. Deletions, withdrawals and anonymisations are reported to
the program so that it can update its copy.

*After a restore or a data reset*

The tokens are destroyed and the API is turned off. Check your data (a restore brings back contacts
anonymised after the backup), turn the API on again and create new tokens. The program must then
read everything again. Moving Folio to another server also requires new tokens.

*Personal data (law 18-07)*

Whoever reads your contacts through the API is a recipient of personal data. Update the processing
register (**Settings -> Processing register**): recipients, purpose, retention. If the program or
its host is outside Algeria, the register must no longer say that nothing is transferred abroad;
check what authorisation is required before you turn the API on.

**Pitfalls**

| Answer | Meaning |
| --- | --- |
| 404 everywhere | The API is off |
| 401 | Missing, wrong, expired or revoked token |
| 403 | Address not allowed, or permission missing |
| 429 | Too many requests: wait the number of seconds given |

`/api/v1/status` shows the address Folio sees for the caller: useful when an address restriction
refuses a call behind a reverse proxy.
