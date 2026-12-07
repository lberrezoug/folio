**What it is for**

Claiming payment for a service. Folio handles four cases: the plain invoice, the **deposit** invoice (a share paid in advance), the **balance** invoice (the rest, deposits deducted), and the **credit note** (which corrects an issued invoice).

**Steps**

*Deposit and balance from an accepted quote*

1. Open the accepted quote, then "Create the deposit invoice" ("Créer la facture d'acompte") and enter the percentage (from 1 to 99 %). A **draft** deposit invoice is created.
2. Later, "Create the balance invoice" ("Créer la facture de solde"): it takes the quote's lines and deducts each deposit already issued.

*Issue an invoice*

3. Menu **Sales and invoicing ("Ventes et facturation") > Invoices** ("Facturation > Factures"). Open the draft, check the client, the lines, the payment term and the additional mentions (editable while it is a draft).
4. Click "Issue" ("Émettre") and confirm. The number FAC-YYYY-NNN is assigned and the due date is set.
5. "PDF" downloads the invoice, with the RIB and the reference to use for the transfer.

*Correct an issued invoice: the credit note*

6. On the issued invoice, click "Issue a credit note" ("Émettre un avoir"). Enter the credit note amount and the reason. The credit note gets a number AV-YYYY-NNN and appears in the invoice's credit notes tab.
7. If needed, then issue a new, correct invoice.

![Page of an issued invoice](captures/facture-emise.png)

**Pitfalls**

- **An issued invoice cannot be edited or deleted.** This is intended: it is an accounting record, kept for 10 years. In the screenshot you can see there is no "Edit" ("Modifier") button any more. Check everything **before** clicking "Issue".
- To fix a mistake, the only way is the **credit note**. It cannot exceed the amount still due on the invoice.
- Numbers follow each other with no gap or duplicate and restart at 001 on 1 January.
- An issued deposit is deducted automatically from the balance: do not deduct it by hand on the lines.
- An "Overdue" ("En retard") invoice is recalculated every day by Folio: it may take that status the day after the due date.
- Creating, issuing or cancelling an invoice, credit note or payment needs the invoicing right ("May handle invoices" box, see "Users and security"): an accountant or a sales account without it can only view them or has no access.
