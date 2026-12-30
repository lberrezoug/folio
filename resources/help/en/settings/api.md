**What it is for**

The API lets another program read your clients, so that you do not type them twice. It can
also prepare drafts, if you allow it. Folio stays the reference: the other program deletes
nothing but missions and tasks, and issues, sends, accepts, collects or deletes only with permissions made for that.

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
| Mission tasks | title, state, dates |
| Quotes, with amounts | number, subject, state, dates, company, total and lines, drafts included |
| Invoices, with amounts and payment state | number, subject, state (paid, partly paid, overdue), dates, company, total, amount paid and remaining, lines, drafts included |
| Company details | legal form, address, NIF, RC, NIS |
| Contact details | phone, signatory, billing contact, language |
| Contracts, with amounts | one contract in full, drafts included |
| Payments and credit notes | date, amount, method, reference; number, amount and reason of a credit note |
| PDF of quotes and invoices | the document as you print it, drafts included |

Never sent: notes, attached files, user accounts, inbound requests. Take care with titles: an amount typed
into a title or a subject is sent with it.

*Letting a program prepare drafts*

The **Prepare drafts (write)** permission is never ticked for you. With it, the program can:

- create a **draft quote**, with or without prices. A line without a price shows "To be completed":
  the quote cannot be issued or sent until you enter it;
- **prepare the mission** of a quote. You see it on the quote page; the mission and its tasks are
  created when you file the signed quote;
- change the **state of the tasks** (to do, in progress, done) of the missions prepared this way.

The **Prepare draft invoices (write)** permission is separate. The program can then create a plain draft
invoice, or the deposit or the balance of an accepted quote, computed by Folio. The number is assigned only
when you issue the invoice.

Everything it creates shows "Created by the API" with the name of the token, and is written in the
activity log. If you delete a draft, the same request does not bring it back.

If you had already created a mission by hand on the quote, Folio does not add a second one: choose
**Create the mission** or **Delete the preparation** on the quote page.

*Letting a program write tasks*

With **Add and change tasks (write)**, the program can add tasks to **every** mission of a shared company, even one
created by hand, and change the title, state, due date and end date of all its tasks, including the ones you wrote. A
task it adds shows the name of the token. If you delete it, the same request does not bring it back. Nothing changes on a
closed or cancelled mission.

*Letting a program manage missions*

- **Missions in full, with the daily rate**: linked contact, quote and contract, rate and recorded time.
- **Create and change missions (write)**: the program creates a mission from a quote or a contract, and changes the title,
  state, dates and rate of any mission of a shared company. If you changed it after the program read it, its change is
  refused: yours stays.
- **Delete missions (final)**: the mission goes with its tasks, checklists and **recorded time**. A mission that holds a
  time sheet, a report, an acceptance report, a sheet or an invoice cannot be deleted.
- **Delete tasks (final)**: the recorded time stays on the mission.

*Letting a program write companies and contacts*

With **Create and change companies (write)** and **Create and change contacts (write)**, the program can add records
and change those of **every** shared company, including the ones you typed. If you changed a record after the program
read it, its change is refused: yours stays. Notes, the sharing choice and issued invoices are never touched. The
activity log shows the token and the fields changed.

**Prepare draft contracts (write)** creates drafts: you attach the document and issue the contract.

*Final actions*

Some permissions are marked **(final)**: issuing or refusing a quote, sending it, accepting it with the signed document,
issuing an invoice, recording a payment, deleting a mission or a task. What they do cannot be taken back; an issued invoice is corrected only by a
credit note. Give them one by one, only to a program you trust, and fill in its IP address.

- The program must announce the total it expects: if Folio finds another one, nothing is issued.
- A quote is sent only to its own contact, with your template.
- **Daily limit**: 50 final actions per token and per day. Change it on the API page. When a token reaches it, the next
  actions wait for the next day and you receive an e-mail.

*Which companies*

Clients only, unless you choose otherwise: a company is shared from its first issued invoice, accepted quote, signed contract
(a non-disclosure agreement does not count) or mission. Each company file has a **Sharing with the
API** field: Automatic, Always or Never. Choose Always to let a
program prepare a first quote for a prospect.

To share all your prospects at once, use **Share every company** on the API page (your password is asked). Companies
set to Never stay hidden. A company created by a program is set to Always.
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
| 409 | The record is not in a state that allows the request |
| 410 | You deleted this draft: the program must use a new reference |
| 422 | A field is wrong: the message names it |
| 429 | Too many requests: wait the number of seconds given |

`/api/v1/status` shows the address Folio sees for the caller: useful when an address restriction
refuses a call behind a reverse proxy.
