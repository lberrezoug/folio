# Sales kit: customer journey, legal mentions and templates

How an Algerian auto-entrepreneur runs a client relationship with Folio, from the first contact to
payment, and which mentions client documents must carry. It applies to any activity of the
official ANAE list.

The texts themselves (e-mails, general terms, mission documents, reminders) are not repeated here:
they are the templates shipped with Folio, in `resources/templates/kit/<locale>/` (French and English,
same keys), imported with `php artisan folio:templates:import`. Each step below names the template to
use.

Contracts, amendments and NDAs are not generated: the owner writes them (or receives them from the
client) and attaches the PDF in Contracts, where Folio numbers, links and tracks them.

Algerian terms: NIF (Numero d'Identification Fiscale, tax ID), RIB (Releve d'Identite Bancaire, bank
account identifier), IFU (Impot Forfaitaire Unique, single flat-rate tax), CASNOS (social security
fund for non-salaried workers), RC (Registre du Commerce, trade register), NIS (statistical ID),
DA / DZD (Algerian dinar), ANPDP (personal data protection authority).

## 1. Customer journey

Golden rule: no work starts without a signed quote and a deposit received.

| # | Step | Goal | Templates (key) |
| --- | --- | --- | --- |
| 1 | Prospecting | Get a first conversation | `prospection-premier-contact`, `prospection-relance-j5`, `prospection-relance-j12`, `recommandation` |
| 2 | Qualification | Check need, budget, decision maker, deadline | - |
| 3 | Discovery meeting | Understand the context and what is at stake | `rdv-confirmation`, `rdv-compte-rendu` (your own NDA attached in Contracts) |
| 4 | Proposal and quote | Solution, deliverables, schedule, price | `proposition-commerciale`, `proposition-envoi`, `envoi-devis`, `proposition-relance-j7` |
| 5 | Signature | Signed quote, contract, deposit received | `cgp` or your own terms (PDF); your own contract attached in Contracts |
| 6 | Delivery | Deliver and keep the client informed | `fiche-lancement`, `avancement-hebdo`, `rapport-intervention`, `releve-temps`, `note-livraison` |
| 7 | Acceptance | Signed acceptance report | `pv-reception`, `cloture-mission`, `temoignage` |
| 8 | Invoicing and collection | Get paid, declare revenue | `relance-1-j1`, `relance-2-j15`, `mise-en-demeure` |

### Checklists

Before the first client (once):

- Valid auto-entrepreneur card; NIF and card number entered in Settings > Identity.
- Main and secondary activities declared in Settings > Identity (official ANAE codes).
- Business bank account opened, RIB entered in Settings > Identity.
- Professional e-mail address and signature; logo and colours in Settings > Identity.
- Price list entered in the Catalogue.

Compliance (once):

- Declare the processing "management of prospects and clients" to the ANPDP (law 18-07 as amended);
  Folio keeps the processing register (Compliance).
- Publish a privacy notice next to any contact form.
- Consider professional liability insurance for your activity.
- Note the IFU filing and CASNOS contribution deadlines.
- Keep quotes, invoices, contracts and proofs of payment for 10 years (Folio never deletes them).

By step:

1. Prospecting: one target and one area at a time; personalise each message with a real fact; follow
   up on day 5 then day 12, then mark the opportunity as lost or cold.
2. Qualification: real need, decision maker known, budget, deadline. With two criteria missing, keep
   in touch and come back later.
3. Discovery: send the agenda the day before, restate the need before concluding, announce the date
   of the proposal, send the meeting notes within 24 hours.
4. Proposal: the client's own words for the problem; deliverables, exclusions and assumptions in
   writing; fixed price when the scope is clear; validity 30 days; present it, do not only e-mail it.
5. Signature: quote signed with "Bon pour accord", date and stamp; general terms initialled; deposit
   invoice issued and paid; kick-off meeting set.
6. Delivery: written update every week; any out-of-scope request goes through a priced addendum;
   time recorded every day, even for fixed-price work.
7. Acceptance: deliverables handed over with a delivery note; acceptance report signed, or
   reservations listed with a date; without an answer within 5 working days, tacit acceptance
   (general terms, article 8).
8. Invoicing: balance invoice on the day of acceptance; reminders on day 1 and day 15 after the due
   date, formal notice on day 30; collected revenue declared at the tax deadline.

## 2. Administrative framework

Invoicing without VAT, IFU of 0.5 % on collected revenue, revenue capped at 5,000,000 DA per year
(values configurable in Settings > Tax).

| Rule | Implication |
| --- | --- |
| IFU of 0.5 % of **collected** revenue, with an annual minimum | An invoice paid in March is taxed in March, not when it is issued |
| The IFU replaces IRG, IBS, TAP and VAT | No VAT on quotes and invoices |
| Annual revenue cap | Folio tracks the cumulative revenue (Dashboard, Revenue book) |
| No trade register (RC) | The auto-entrepreneur card and the NIF replace the RC on documents |
| CASNOS contribution | To be budgeted on top of the IFU |

### Mentions on every quote and invoice

Folio prints them from Settings > Identity and the document data:

- First and last name (or the name chosen in Settings > Identity), then the activity.
- Address, phone, e-mail, website.
- Auto-entrepreneur card number and NIF.
- Client's name, address, NIF and RC (or NIS).
- Unique number and date of the document.
- Description, quantity, unit price, total.
- « TVA non applicable — auto-entrepreneur soumis à l'IFU » (always printed in French; followed by
  its translation on a document in another language).
- Total amount in words (in French, plus the document language).
- Payment method, due date and RIB.

No official text sets this list out in detail: have it validated once by the tax office or an
accountant. Prefer bank transfer or cheque: a cash payment may trigger stamp duty and leaves fewer
traces for collection.

## 3. Prices and payment

| Format | When | Invoicing |
| --- | --- | --- |
| Fixed price | Defined deliverable | Deposit on order, balance on acceptance |
| Recurring | Ongoing service, a few days or sessions per month | Monthly invoice, 3 or 6 month commitment |
| Time spent (day, hour, session) | Unclear scope or one-off work | Signed time sheet, monthly invoice |

Rules worth keeping: a deposit of 30 to 50 % before any start, payment within 30 days, travel outside
your wilaya invoiced on top or explicitly included, offers valid 30 days, a discount only in exchange
for something (reduced scope, faster payment, a citable reference), prices reviewed every January.

The revenue cap sets the minimum useful rate: divide the cap by the number of days (or sessions)
you can sell in a year.

## 4. Numbering

- Quotes DEV-YYYY-NNN, proformas PRO-YYYY-NNN (outside the invoice sequence), invoices FAC-YYYY-NNN,
  credit notes AV-YYYY-NNN, contracts CTR-YYYY-NNN.
- Numbers are assigned when the document is issued: no gap, no duplicate, restart at 001 on 1 January.
- An issued invoice is never modified or deleted: a mistake is corrected with a credit note.
