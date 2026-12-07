**What it is for**

Losing nothing if the server fails or if you delete something by mistake. Backups are automatic; your role is mostly to **keep the secrets** and to **check from time to time**.

**Steps**

*Day to day*

1. Every night, Folio backs up the database and the files (supporting documents, signed quotes and contracts) into an **encrypted** archive, copied outside the hosting. You have nothing to start.
2. If a backup fails or is too old, you receive an alert e-mail. Do not ignore it: tell the person who administers your server.
3. Store **outside the server** (password manager **and** paper) the three secrets: the application key (`APP_KEY`), the archive password (`BACKUP_ARCHIVE_PASSWORD`) and the access key to the backup server.

*From Folio*

Owner only: **Settings > Backups** lists the archives (the last 7 nights, 4 weekly, 12 monthly) and lets you **Run a backup now** (before a risky operation), **Download** an archive, or **Send a backup file** kept on your computer, which joins the list.

*Every month*

4. Do the "monthly review": activity log (**Settings** ("Paramètres") menu), active sessions, and the **restore test** (the `folio:backup:test-restore` command, run on the development computer by the person in charge of the technical side, never on the production server). It proves that the latest backup really reopens and that the figures are identical.

*In case of disaster*

5. Restoring is done from Folio, by the owner: **Settings > Backups** ("Sauvegardes"), **Restore** button on the archive you want, then type the word **RESTAURER** and your password. Folio first backs up the current state, then stops the application while it restores. For an archive from another installation, you need its archive password and its `APP_KEY`. If Folio no longer starts at all, contact your technical administrator with `docs/backup-restore.md`.
6. After restoration, check: your login with two-factor authentication, an invoice and its PDF, a payment attachment, and the dashboard figures.

*Full export*

7. **Settings > Data export** ("Export des données"), then "Export all data" ("Exporter toutes les données") (password asked). Folio prepares a zip archive: one JSON and one CSV per dataset, and the attached files. The download link works only once and expires after one hour.

**Pitfalls**

- **Without the `APP_KEY` key, a restored database loses its encrypted fields** (NIF, RIB, contact details, exchange notes). Without the archive password, the backup cannot be opened.
- Invoices and payments entered **after** the last backup are lost in a restoration: they must be re-entered, in order and with their original number, before issuing a new invoice.
- The **full export is not a backup**: it is in clear (not encrypted) and cannot be used to restore Folio. Keep it offline, then destroy it when no longer needed.
- A successful backup does not send you an e-mail: no message is normal.
