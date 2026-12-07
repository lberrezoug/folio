**What it is for**

Send your quotes, invoices, proposals, reminders and meeting minutes from Folio, from **your** address, and receive your clients' requests in return. As long as the sending account is not filled in, **no real e-mail leaves**: a banner on the dashboard reminds you.

**Steps**

*Set up sending*

1. **Settings > E-mail**. Fill in the SMTP server of your mail provider (server, port, encryption, username, password), then the sender's address and display name. Your mail provider gives these values; encryption is STARTTLS (port 587) or SSL/TLS (port 465).
2. Confirm with your Folio password, then save. The sending account's password is encrypted and never shown again; left empty on a later edit, the saved one is kept.
3. Click **Send a test e-mail**: Folio writes to your address and tells you whether sending worked.

![E-mail sending settings](captures/parametres-email.png)

*What Folio sends*

4. Quotes, proformas, invoices and credit notes (with the PDF), proposals, reminders, mission updates and meeting minutes: always from a **Send** button that opens a draft you read first. Reminders only leave after you approve them.
5. Your clients reply to the contact address of your identity (**Settings > Identity**).
6. For the team: account invitations, the e-mail sign-in code (two-factor authentication) and alerts (backup failure, two-factor reset).
7. The language of an e-mail follows the client's language (client documents and e-mails) or the person's (internal e-mails).

*Receive*

8. **Settings > Inbound e-mail**: Folio reads a mailbox every 5 minutes and turns messages into inbound requests. See the "Inbound requests" topic.

**Pitfalls**

- With no sending account, nothing leaves, including the e-mail sign-in code: two-factor authentication by e-mail cannot be turned on until sending is set up. The authenticator app always works.
- A sender address that does not belong to your mail server is likely to land in spam: use the SMTP account's address.
- Do the test send with a real mailbox, then check the spam folder too.
- A sent e-mail cannot be recalled: read the draft (recipient, subject, text) before approving.
