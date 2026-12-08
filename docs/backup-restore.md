# Folio backup and restore

This document describes what a backup contains, the monthly restore test and the real restore after a disaster. The server-side configuration (`.env` variables, SFTP access) is in `docs/deployment.md`, section "8. Backups".

## What a backup contains

Every night, `backup:run` (01:30) produces a zip archive `folio-YYYY-MM-DD-HH-MM-SS.zip`, encrypted with **AES-256** using `BACKUP_ARCHIVE_PASSWORD`, and copies it to the disks listed in `BACKUP_DISKS` (the SFTP server in production), in the `folio/` folder:

| Path in the archive | Content |
| --- | --- |
| `db-dumps/mariadb-mariadb.sql` | native database dump (`mariadb-dump`): the reference for restoring |
| `folio-dump.json` | portable, engine-independent dump: all business tables as raw values, the row counts, the amount totals, the SHA-256 hash of each file and the list of applied migrations |
| `private/...` | private files from `storage/app/private`: payment proofs, quotes, contracts, signed acceptance reports and time sheets |

Not backed up: sessions, cache, the queue, temporary full exports (`private/exports`) and the code (it is in the Docker image).

Retention (`backup:clean`, 01:00): all backups from the last 7 days, then one per week for 4 weeks, then one per month for 12 months. `backup:monitor` (02:30) sends an e-mail to `BACKUP_NOTIFY_MAIL` if the latest backup is more than one day old or if storage exceeds `BACKUP_MAX_STORAGE_MB`. A failed backup or cleanup also sends an e-mail. A successful backup does not.

### From the application

Settings > Backups (owner only) lists the archives of every disk in `BACKUP_DISKS`.

- **Back up now** queues the same backup as the nightly one, named `folio-manual-YYYY-MM-DD-HH-MM-SS.zip`. It runs on the `backups` queue, drained by the scheduler every minute, in the background. One at a time. Retention applies to manual archives too.
- **Download** asks for the password again and gives a signed link valid for 10 minutes. The archive stays encrypted.

- **Send a backup file** uploads a zip kept on your computer (in 8 MB chunks, 8 GB at most). It joins the first disk of `BACKUP_DISKS` as `folio-uploaded-...zip`. Retention and `backup:monitor` count it from its upload date.
- **Restore** brings Folio back to the state of an archive: see below.

Every operation is logged.

### Restore from the application

The archive is checked first and the numbered documents and payments that would be lost are listed. The restore asks for the password and a typed confirmation, then runs on the `backups` queue with Folio in maintenance mode:

1. backup of the current state (`folio-before-restore-...zip`); nothing happens if it fails;
2. database loaded from `folio-dump.json`: in one transaction, or, for an archive from an earlier version, by recreating the tables, loading them and running the newer migrations;
3. row counts, amount totals and encrypted fields checked, private files swapped (the replaced folder is kept beside, as `private.before-restore-...`);
4. everyone signs in again, with the accounts of the archive.

A failure leaves, or brings back, the previous data. If the process is killed, the scheduler restores the database and lifts maintenance mode after about 30 minutes. Numbering returns to the state of the archive: enter the lost documents again, in order, before issuing new ones. An archive from a newer version is refused: update Folio first.

**On a new installation:** install Folio, sign in, send the archive, then give the old backup password and the old `APP_KEY` in the restore window if they differ. The data is encrypted again with the new key.

### The three secrets to keep offline

Without them, a backup is unusable. Store them in the password manager **and** on paper, somewhere other than the server:

1. `APP_KEY`: it encrypts the sensitive fields (NIF (tax ID), RIB (bank account identifier), contact details, exchange notes) and the MFA secrets. With a different key the database restores, but these fields are lost.
2. `BACKUP_ARCHIVE_PASSWORD`: without it, the archive cannot be opened.
3. The SFTP private key (and its passphrase): it gives access to the off-site archives.

## Monthly restore test (separate machine)

Do it every month, together with the review of the audit log and sessions. It runs on a separate test machine (a development setup is fine), **never in production** (the command refuses).

1. Fetch the latest archive. Either over SFTP (FileZilla, WinSCP) from `BACKUP_SFTP_ROOT/folio/`, or by putting the same `BACKUP_SFTP_*` variables and `BACKUP_DISKS=backup-sftp` in the local `.env`: the command then picks the most recent one by itself.
2. In the `.env` of the test machine, set the production `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD` for the duration of the test.
3. Choose the blank database. By default, a SQLite file `storage/app/restore-test.sqlite`, created if needed. To test on the production engine, the Docker database:

   ```dotenv
   RESTORE_TEST_DB_CONNECTION=mariadb
   RESTORE_TEST_DB_HOST=127.0.0.1
   RESTORE_TEST_DB_PORT=3306
   RESTORE_TEST_DB_DATABASE=folio_restore  # a database created empty for the occasion
   RESTORE_TEST_DB_USERNAME=folio
   RESTORE_TEST_DB_PASSWORD=
   ```

4. Run the test:

   ```bash
   php artisan folio:backup:test-restore storage/app/folio-2026-12-01-01-30-00.zip --fresh
   ```

   Without an argument, the command takes the most recent archive from the `BACKUP_DISKS` disks. `--fresh` empties the target database if it already contains tables (last month's test).

5. Read the report. The command stops at the first discrepancy and exits with an error. It checks, in order:
   - every file in the archive is AES-256 encrypted and the password opens it;
   - the native dump is present (`--allow-missing-native-dump` only for an archive made with `--only-files`);
   - every private file has the SHA-256 hash recorded at backup time;
   - the backup does not come from a newer code version than the one on the test machine (otherwise, update the test machine);
   - `APP_KEY` is the one that encrypted the data;
   - after migrating the blank database and loading the portable dump: same row count in every table, same totals of invoices, payments, credit notes and quotes to the cent, and every encrypted field decrypts.

   The test succeeds when the last line starts with "Restore succeeded" ("Restauration réussie" in French, the language of the application).

6. Put the local `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD` back, delete the downloaded archive and the test database (`storage/app/restore-test.sqlite` or `folio_restore`).

Record the date and result in the tracking log (monthly review). On failure, fix the cause (password, key, incomplete backup) and run a manual backup (`php artisan backup:run` on the server) before repeating the test.

## Real restore after a disaster

Follow this when the production database or files are lost. It starts from the **native dump**, which recreates the database identically (indexes, sequences, constraints).

1. Put Folio in maintenance mode: `php artisan down`.
2. Download the chosen archive from the SFTP server and open it with 7-Zip (`7z x folio-....zip`, password `BACKUP_ARCHIVE_PASSWORD`). Windows Explorer cannot open an AES-256 archive.
3. First verify the archive on the test machine with `folio:backup:test-restore` (previous section): this way you know it is complete before touching production.
4. Restore the database, emptied beforehand (drop its tables, or use a new database):

   ```bash
   mysql -u folio -p folio < db-dumps/mariadb-mariadb.sql
   ```

5. Put the private files back: copy the archive's `private/` folder into `storage/app/private/` (same paths), then `chmod -R u+rwX,go-rwx storage/app/private`.
6. Check that the production `.env` has the same `APP_KEY` as at backup time.
7. `php artisan migrate --force` (applies migrations newer than the backup, if any), `php artisan folio:api:reset`, `php artisan optimize`, then `php artisan up`.
8. Check: login with MFA, an invoice and its PDF, a payment attachment, the dashboard (revenue and ceiling identical to the last known figures).

Payments and invoices entered after the backup must be re-entered from paper records or e-mails. The next invoice number resumes after the last restored number; if invoices had been issued after the backup, re-enter them **in order and with their original number** before any new issuance, so as not to create a gap or a duplicate.

## Read-only API tokens

The dump Folio restores from does not contain the API tokens, and `storage/app/api/` is not backed
up. The native database dump of the same archive does hold the token fingerprints (never a token):
without their seal file they open nothing. A
restore or a data reset made in Folio destroys the tokens and turns the API off. After loading a SQL
dump by hand, tokens revoked since the dump stay refused, but Folio cannot notice the load: older
sharing choices come back and clients are not told to read again. Run `php artisan folio:api:reset`. After a
move to a new server, create new tokens.

## Demo data and reset

"Settings > Demo data and reset" (owner only) loads fictitious records into an empty database, without creating an account or changing a setting. The reset erases the business data, its files and the numbering (the service catalogue only if asked), and keeps accounts, settings, templates, pipeline stages, the processing register, the activity log and the backups. It asks for an acknowledgement of the 10-year retention, a typed word and the password, runs on the `backups` queue in maintenance mode, and first takes a backup (`folio-before-reset-...zip`): restoring it undoes the reset.

## Full data export

Distinct from the backup: "Paramètres > Export des données" (Settings > Data export; owner only, password asked again) produces an **unencrypted** zip archive with one JSON and one CSV per data set, the encrypted fields **in clear text**, the settings and the attached files. It is meant for taking your data to another tool or handing it to an accountant, not for restoring Folio. The download link works only once and expires after one hour; the archive is then deleted from the server. Keep it encrypted and offline.
