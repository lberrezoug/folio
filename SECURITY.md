# Security policy

Folio holds personal and financial data, so security reports are taken seriously.

## Supported versions

Only the latest release receives security fixes. Update with `install.sh` as described in
[`docs/deployment.md`](docs/deployment.md).

## Reporting a vulnerability

Please do **not** open a public issue, discussion or pull request for a vulnerability.

Use GitHub's private reporting instead: open the **Security** tab of this repository, choose
**Report a vulnerability**, and describe:

- what you found and where (page, action, file or request);
- the steps to reproduce it, and the version of Folio;
- the impact you expect (for example, which data can be read or changed, and by which role).

You can expect an acknowledgement within a few days. A fix is prepared privately, released as a new
version, and credited to you in the release notes if you wish.

## Scope

In scope: authentication and two-factor authentication, roles and permissions, file uploads and downloads,
editable templates, the activity log, encrypted data, backups and restore, and the HTTP headers.

Out of scope: findings that need access to the server or to the `.env` file, denial of service through
volume, and reports about third-party software that Folio does not ship.

The measures already in place, with the code and the test behind each one, are listed in
[`docs/security.md`](docs/security.md).

## For people who run Folio

- Keep `APP_KEY`, `BACKUP_ARCHIVE_PASSWORD` and the backup access key outside the server: without
  `APP_KEY`, encrypted fields cannot be read after a restore.
- Run `install.sh` as an ordinary user, never as root, and keep two-factor authentication on for every account.
