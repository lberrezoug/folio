# Contributing to Folio

Thank you for your interest. Folio is a self-hosted application for Algerian auto-entrepreneurs; it is
built step by step, with tests first, and kept small and readable.

## Before you start

- Contributions start with an **issue**: report a bug, suggest an improvement or discuss a feature there.
  Pull requests are reserved for collaborators invited by the maintainer; if you would like to help
  regularly, say so in an issue.
- Forking is free, within the terms of the [MIT license](LICENSE).
- For a security problem, follow [`SECURITY.md`](SECURITY.md) instead of opening an issue.
- Read [`docs/specification.md`](docs/specification.md) and [`docs/security.md`](docs/security.md): the
  business rules (amounts, numbering, immutable invoices) and the security rules must be preserved by every change.

## Rules of the project

- **English only** for everything on GitHub: code, comments, documentation, commit messages, pull requests.
  Code and configuration comments are plain ASCII.
- **The interface is in French and English**: every user-facing string goes through `__()` and has an entry in
  `lang/fr` and `lang/en` (see [`docs/translations.md`](docs/translations.md)). Help topics exist in both
  languages under `resources/help/<locale>/`.
- **Money**: decimal(14,2) columns and `brick/math`, never floats.
- **Database**: MariaDB 10.11 only. A migration that is already released is never edited.
- **Nothing is installed on the host**: PHP, Composer, Node and the database run in Docker.
- **Tests first**: write the failing test, then the code. Anything touching authentication, files, templates or
  personal data also needs a security review.

## Development setup

See the "Develop it" part of the [README](README.md#quick-start). Collaborators run the checks before every pull request:

```bash
docker compose exec app composer check
docker compose exec -e COMPOSER_PROCESS_TIMEOUT=0 app composer test:mariadb
```

`composer check` runs Pint, Larastan, Pest and `composer audit`. Run only one test suite at a time.

## Pull requests (collaborators)

- Branch from `main`, keep the change focused, and write commit messages in the imperative
  (`feat:`, `fix:`, `docs:`, `chore:`).
- Fill in the pull request template: summary, type of change, security and data impact, database and
  deployment notes.
- Never commit secrets, `.env` files, backups or screenshots that show real data. Demo screenshots only.
