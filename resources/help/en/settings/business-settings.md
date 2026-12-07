**What it is for**

Entering once and for all what appears on your quotes, invoices and contracts: your identity, bank details, usual terms. These settings are on the **Settings** page ("Paramètres"): open your account menu (your initials, top right), then **Settings**. The page has two blocks, "General settings" (Business, Users and security, E-mail, Data and compliance) and "Module settings" (Prospecting, Sales and invoicing, Missions and documents); "< Settings" takes you back to the list.

![Dashboard](captures/tableau-de-bord.png)

**Steps**

1. **Identity** ("Identité"): first name, last name, activity, address, phone, e-mail, website, auto-entrepreneur card number, NIF, bank, RIB, logo (PNG, JPG or SVG, 2 MB maximum, with a variant for dark mode), main colour and accent colour, footer text and extra legal mentions. You can also upload a **stamp and signature** image (a PNG with a transparent background): each document layout chooses where to print it. Also declare your **activities** (official ANAE list): they are used to offer the matching templates and typical services. Save.
2. **Tax** ("Fiscalité"): annual ceiling on collected revenue (5,000,000 DA by default), IFU rate and annual minimum IFU.
3. **Documents**: numbering prefixes (DEV, PRO, FAC, AV, CTR), quote validity, payment term, deposit percentage, and the quote sending e-mail (the "envoi-devis" template). These are the default values offered on each new document.
4. **Missions**: number of hours per billed day, and the items of the kick-off and closing checklists.
5. **Pipeline stages** ("Étapes du pipeline"): labels, order and colour of the prospect tracking columns.
6. **Reminders** ("Relances"): the schedule for unpaid-invoice reminders (see "Manage payment reminders").
7. **Tax deadlines** ("Échéances fiscales"): your reminders (title, day, month, notice in days).
8. **Data retention** ("Conservation des données"): time without contact before a prospect is flagged "To anonymise" ("À anonymiser") (3 years by default).

**Pitfalls**

- The NIF and RIB are encrypted in the database: for this the server keeps a secret key (`APP_KEY`). Without this key, these fields would be lost. Your installer must keep a copy outside the server.
- Changing the identity also changes how documents **already issued** look the next time they are printed: the identity (name, address, NIF, RIB) is not frozen at issue. Only the client's details are. Get it right before issuing.
- Folio applies no VAT: the mention "TVA non applicable - auto-entrepreneur soumis a l'IFU" (not subject to VAT - auto-entrepreneur under the IFU) is added automatically.
- Change the ceiling or the IFU only if the regulations change: these values drive the dashboard alerts.
