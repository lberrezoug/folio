**What it is for**

Getting Folio ready before your first quote: say who you are, connect the e-mail sending and prepare your services. Allow half an hour. The settings are done in the order below; the last ones are optional.

**Before you start**

On your very first sign-in, Folio asks you to set up **two-factor authentication** (an app on your phone, then recovery codes to write down). Follow the on-screen instructions: they are self-explanatory. The details, and what to do if you lose your phone, are in "Users and security", which you can read afterwards.

**Steps**

Every setting opens from the **round menu with your initials** (top right), then **Settings** ("Paramètres"). The page has two blocks, "General settings" and "Module settings"; "< Settings" takes you back to the list.

![Settings page](captures/parametres.png)

1. **Identity** (Business > Identity): first name, last name (the first line of documents is "first name LAST NAME"; the **Name shown at the top of documents** field replaces it if you prefer a trade name), address, phone, e-mail, website, **auto-entrepreneur card number**, **NIF**, bank and **RIB**, then your logo and colours. Declare your **activities** (official ANAE list): Folio uses them to offer the right templates and services. Save. This information is printed on all your documents: check it carefully before the first one.
2. **Tax** (Sales and invoicing > Tax): annual ceiling of collected revenue (5,000,000 DA by default), IFU rate and annual minimum.
3. **Documents** (Sales and invoicing > Documents): numbering prefixes, quote validity, payment term and default deposit percentage.
4. **E-mail** (E-mail > E-mail): the sending server of your mailbox, then **Send a test e-mail**. Until it is done, **no e-mail leaves** (quotes, invoices, reminders): a banner on the dashboard reminds you. To also receive the requests of your website, set **Inbound e-mail** afterwards (see "Inbound requests").
5. **Services and templates**: in **Sales and invoicing > Catalog**, **Generate from my activities** creates your typical services (with no price: enter them, then activate them). In **Missions and documents > Templates**, the same action creates your e-mail and document templates.
6. **Appearance** (Business > Appearance), optional: interface style, font and accent colour.
7. **Team**, optional: **Users > Invite** to add an accountant or a sales account.
8. **Try it safely**, optional: **Demo data and reset** loads a fictitious agency (companies, quotes, invoices...) into an empty database, to explore every screen. The reset then erases it.
9. **Your first quote**: create a company (**New > New prospect**), then a quote (**New > New quote**). See "Quotes and proformas".

![Identity and contact details](captures/identite.png)

**Pitfalls**

- The identity information is **read again every time a PDF is generated**: if you change it later, documents already issued take the new details the next time they are printed. Get it right before issuing your first invoice.
- The NIF and the RIB are encrypted in the database with the application key: your installer must keep a copy of it outside the server (see "Backups and restoration").
- Without a configured sending server, the e-mail sign-in code cannot be turned on either: the authenticator app always works.
- Before entering real data, check that backups work (**Settings > Backups**: run one and download it).
- This help is in the round menu with your initials (**Help**), at any time. **About** gives the version of Folio.
