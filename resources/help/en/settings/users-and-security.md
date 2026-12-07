**What it is for**

Decide who can use Folio and what each person can do, and protect the accounts. Signing in always takes a password **and** a temporary code (two-factor authentication, or 2FA). This page is for the **owner** only.

**Steps**

*Signing in for the first time*

1. Open the address of Folio given to you by your installer or the owner. There is no registration: your account was created for you, or you received an invitation link. Any other address of the site leads to the sign-in page.
2. Enter your e-mail address and your password, then click "Connexion" (sign in).
3. Folio asks you to set up two-factor authentication: install an authenticator app on your phone (Google's, Microsoft's or your password manager) and follow the on-screen instructions.
4. Folio gives you **recovery codes**: write them down right away on paper or in your password manager, somewhere other than your phone.
5. On later sign-ins, after the password, enter the 6-digit code of the app: the sign-in confirms itself at the sixth digit.

![Sign-in page](captures/connexion.png)

![Entering the 6-digit code](captures/mfa-code.png)

*Invite a person*

1. **Settings > Users**, **Invite** button. Enter the full name, the e-mail address, the role and the interface language.
2. Folio sends a single-use link, valid for 48 hours. The person chooses a password, then sets up two-factor authentication. If e-mail is not configured, copy the link shown: it is not displayed again.
3. Follow invitations in **Settings > Invitations** (pending, accepted, expired); a pending invitation can be revoked, and its link stops working.
4. There is no limit on accounts, neither per role nor in total.

![List of users with their roles](captures/utilisateurs.png)

*Choose the role*

5. The role sets what the account can see and change:
   - **Owner**: everything, including settings, backups, export and data reset.
   - **Accountant (read-only)**: views billing, invoices, payments and the revenue book, changes nothing.
   - **Administrator (read-only)**: views everything except settings, changes nothing.
   - **Sales**: works on companies, contacts, interactions, opportunities, quotes and proformas; views missions and the catalogue.
6. To change a role: **Settings > Users**, **Change role** action on the account's row.

*Give the invoicing right*

7. An accountant or a sales account can also create, issue and cancel invoices, credit notes and payments: on the row, **Invoicing right** action, **May handle invoices** box, then your password. The **Invoices** column of the list shows who has it.
8. Every action stays recorded under the person's name, and the other owners receive an alert when the right changes. Changing an account's role clears its box.

*Two-factor authentication*

9. On the first sign-in, each person sets up an authenticator app (a 6-digit code); Folio gives them **recovery codes** to keep away from their phone.
10. Each person can also turn on the **e-mail code**: **round menu with your initials > Profile > Two-factor authentication (2FA)**, "Codes de vérification par email" section, **Configurer** button. It is a fallback, valid for 10 minutes, and only offered when Folio's e-mail sending is configured (**Settings > E-mail**).
11. On the same screen, each person can **regenerate their recovery codes** or **turn off** a method.

![Two-factor authentication in the profile](captures/profil-2fa.png)

*When someone loses their phone and their codes*

12. **Settings > Users**, **Reset 2FA** action on the row, then your password. Folio removes their methods, closes their sessions, tells them by e-mail, and they set up two-factor authentication again at their next sign-in. Check who is asking first.
13. For an **owner**, the reset is done from the server console: `docker compose exec web php artisan folio:reset-mfa address@example.com`.

*Sessions and accounts*

14. **Settings > Active sessions** lists the signed-in devices (browser, IP address, last activity). You can revoke a session, or **Close my other sessions** if in doubt.
15. An account that must no longer be used is **deactivated**: it is kept for the history, its sessions are closed, it cannot sign in, and you can **reactivate** it. Deleting is only possible when the account left no trace in the activity log.
16. A read-only account sees a notice at the top of every page: it can view everything but change nothing, and must ask the owner for any change.

**Pitfalls**

- Without the app code or a recovery code, **nobody can reopen the account for you** unless the owner (or, for the owner, the technical administrator) resets the two-factor authentication. Each recovery code works once: if few are left, regenerate them from your profile.
- After several failed sign-in attempts, signing in is blocked for a few minutes: wait before trying again.
- A session lasts 8 hours; after that, you must sign in again.
- You receive an alert e-mail when your account is opened from a new device. If it is not you, change your password and close the unknown sessions in **Settings > Active sessions**.

- An e-mail code is **weaker** than an app: anyone who reads the mailbox can sign in if they know the password. Keep the app as the main method, especially for an owner.
- Recovery codes are only shown when created: write them down right away.
- The two password prompts (invoicing right, reset) are intentional: they stop a session left open from being used to hand out rights.
- The invoicing right does not give access to settings, backups or data export: those stay owner-only.
- An account that has acted in Folio cannot be deleted, only deactivated: this is normal, the history stays readable.
