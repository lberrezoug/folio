# Deploying Folio (Docker image, `install.sh`)

The server receives no source code and no development tools: only the image
`ghcr.io/lberrezoug/folio:<version>` (a public image), three Compose files and a `.env`,
all written by `install.sh`.

Folio runs behind **any reverse proxy that runs in Docker and provides HTTPS**: Caddy, Traefik, Nginx
Proxy Manager, BunkerWeb... None is required. Section 3 lists what the proxy must do and gives two
complete examples: **Caddy** (the simplest, it obtains the certificate by itself) and **BunkerWeb**.

Related documents: `docs/specification.md` (specification), `docs/backup-restore.md` (backups and
restoration), `docs/security.md` (security), `docs/sales-kit.md` (texts and document templates),
`docs/interface.md` (panel interface). The user guide is built into Folio
(user menu > Help), from `resources/help/<locale>/`.

```
Internet --443--> reverse proxy (HTTPS certificate)
                     |  HTTP on the Docker network of the reverse proxy
                     v
                  folio-web:8080  (nginx + PHP-FPM)  -->  folio-mariadb:3306
                  folio-scheduler (scheduled tasks, e-mail queue)
```

- Only `folio-web` joins the network of the reverse proxy. No port 80/443 is published by Folio;
  `127.0.0.1:8080` is for troubleshooting through an SSH tunnel. The other containers stay on the private
  `folio` network with no published port (not `internal`: PHP must reach the SMTP server and the backup server).
- Code is read-only in the image; only `storage/` and `data/mariadb/` (in the installation folder)
  are written. The PHP containers have no Linux capabilities and no privilege escalation, and run under
  the UID of the user who ran `install.sh`.
- Default folder: `/data/apps/folio` (a question asked by `install.sh`).

## 1. Once per server

- Docker Engine with the Compose plugin.
- A user in the `docker` group (called `deploy` below); `/data/apps/folio` belongs to it
  (as root: `mkdir -p /data/apps/folio && chown deploy:deploy /data/apps/folio`).
- A domain name pointing to the server, and a **reverse proxy running in Docker** (section 3 shows how
  to start one). Note the name of its Docker network: `docker network ls`.

## 2. Install and update: the same command

`install.sh` **refuses to run as root**. Run it as the user that owns the installation (for example
`deploy`): log in with `su - deploy` first (or `ssh deploy@<server>`). The same user is used for every
later update, because the containers run under its UID.

```bash
su - deploy                      # install.sh refuses to run as root
cd /data/apps                    # anywhere: install.sh asks for the installation folder
docker run --rm --entrypoint cat ghcr.io/lberrezoug/folio:X.Y.Z /opt/folio/install.sh > install.sh
bash install.sh
```

Questions (Enter keeps the value in brackets; on update, the answers come from the existing `.env`):

| Question | Default |
|---|---|
| Installation folder | `/data/apps/folio` |
| Domain | `folio.example.com` |
| Exposure | `proxy` (behind a reverse proxy in Docker); `standalone` = port published on the host |
| Name of the Docker network of your reverse proxy | **none**: you must type it. The script lists the networks of the server and refuses an unknown name |
| Trusted range | read from that network: Laravel's `TRUSTED_PROXIES` and nginx's `set_real_ip_from` |
| Web container name | `folio-web` (the target of the reverse proxy) |
| Troubleshooting port on 127.0.0.1 | `8080` (`none` = no port) |
| In `standalone`: listening port and address | `8080`, `127.0.0.1` (`0.0.0.0` = all interfaces, plain HTTP) |
| Version | that of the image the script came from |
| Backup alerts | e-mail address (`none` = no alert) |

`bash install.sh --yes` replays the run without questions (values from `.env`, or exported `FOLIO_*`
variables). On a first installation, `FOLIO_PROXY_NETWORK` must then be exported too.
Local additions to the Compose configuration (for example labels of a reverse proxy in autoconf mode):
an optional `compose.local.yml` file in the installation folder, appended to `COMPOSE_FILE` by
`install.sh` and kept across updates (never edit the provided Compose files).
Every answer is validated (domain, names, ports, address ranges, e-mail) before it reaches `.env`,
Compose or nginx; a range covering all addresses is refused.

First installation: `install.sh` writes `.env` (mode 600) with `APP_KEY`, the database password and the
backup password generated on the server and never displayed. Then:

```bash
cd /data/apps/folio
docker compose exec web php artisan folio:create-owner   # owner account (password typed by you)
grep BACKUP_ARCHIVE_PASSWORD .env                         # store offline: without it, backups are unreadable
```

At startup, the web container waits for the database, **takes a dump if migrations are pending**
(`storage/backups/pre-migrate/`, private, last 5 kept), applies the migrations and rebuilds the caches.
The scheduler starts only after that.

Check through the tunnel before opening to the public: `ssh -L 8080:127.0.0.1:8080 <server>`, then
`http://127.0.0.1:8080/app/login`.

## 3. The reverse proxy

Whatever the product, the proxy must:

1. **Share a Docker network** with `folio-web` (the one named at the "Docker network" question).
2. **Terminate HTTPS** for the domain and forward the requests to `http://folio-web:8080`
   (the web container name; internal port 8080).
3. **Pass `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host`**. Folio trusts them only from
   the trusted range (`TRUSTED_PROXIES`).
4. **Accept request bodies of at least 16 MB** (10 MB files plus the envelope; nginx and PHP are aligned).
5. **Not cache `/app` or `/livewire`**. Websockets are not needed (Livewire does not use them).
6. Do HTTP to HTTPS redirection itself (Folio only answers on its internal port 8080).

On the Folio side there is nothing else to set: `TRUSTED_PROXIES` limits trust in `X-Forwarded-*` headers to
the proxy range; Folio's own Content-Security-Policy, `X-Frame-Options: DENY` and Permissions-Policy
(passkeys allowed for `self`) take precedence over the proxy's; if the proxy adds HSTS, keep
`SECURITY_HSTS=false` (a single header); cookies are `Secure` (`SESSION_SECURE_COOKIE=true`); generated links
always use `APP_URL`.

Known trade-offs:
- The whole proxy range is trusted: another container on the same Docker network could reach `folio-web` and
  forge `X-Forwarded-*`. To trust the proxy only, give it a fixed IP and answer that IP as a `/32` to the
  "Trusted range" question.
- The troubleshooting port arrives from the gateway of the proxy network (the host), hence from the
  trusted range: only a user already logged in over SSH can use it.
- Settings -> E-mail: the "Server" field accepts an internal name or a private IP (owner only,
  password required, error shown truncated).
- The token of an invitation link (single use, signed, 48 h) appears in the access logs of the reverse
  proxy; it is masked in those of `folio-web`.

Image protections: PHP-FPM listens on 127.0.0.1 only (no other container can speak FastCGI to it);
only `index.php` is executed; `/up` (health check) answers 403 from outside the container;
dumps and backups live in private folders (700); a Release is refused if the tag is not on `main`.

### 3.1 Example with Caddy

Caddy obtains and renews the HTTPS certificate by itself and sets the `X-Forwarded-*` headers. Folio and
Caddy only share a Docker network. Before starting: an A record of the domain pointing to the server (AAAA
only if the server has IPv6), and ports 80 and 443 open.

```bash
docker network create folio-proxy
mkdir -p ~/caddy && cd ~/caddy
```

`~/caddy/Caddyfile` (replace the domain; `folio-web` is the web container name):

```
folio.example.com {
    request_body {
        max_size 16MB
    }
    reverse_proxy folio-web:8080
}
```

`~/caddy/compose.yml`:

```yaml
services:
  caddy:
    image: caddy:2
    restart: unless-stopped
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy_data:/data
    networks:
      - folio-proxy

volumes:
  caddy_data:

networks:
  folio-proxy:
    external: true
```

Start it (`docker compose up -d` in `~/caddy`), then run `install.sh` (section 2): to the question
"Name of the Docker network of your reverse proxy", answer `folio-proxy`. Keep `folio-web` as the web
container name. Open `https://folio.example.com/`: Caddy gets the certificate on the first request.

### 3.2 Example with BunkerWeb

BunkerWeb creates the `bw-services` Docker network: answer that name to the "Docker network" question.
In its web interface:

1. DNS: an A record for the domain -> your server's IP address (add AAAA only if the server has IPv6),
   **before** creating the service.
2. Settings:

| Setting | Value | Why |
|---|---|---|
| `SERVER_NAME` | `folio.example.com` | one certificate per name |
| `AUTO_LETS_ENCRYPT` | `yes` | |
| `USE_REVERSE_PROXY` | `yes` | |
| `REVERSE_PROXY_HOST` | `http://folio-web:8080` | fixed container name, internal port 8080 |
| `REVERSE_PROXY_URL` | `/` | |
| `REVERSE_PROXY_WS` | `no` | Livewire does not use websockets |
| `MAX_CLIENT_SIZE` | `16m` | 10 MB files + envelope; aligned with nginx and PHP |
| `WHITELIST_COUNTRY` | e.g. `DZ` (optional) | restrict access to one country |
| `COUNTRY_IGNORE_URI` | `^/\.well-known/acme-challenge/` | when restricting countries: Let's Encrypt validates from abroad |
| `USE_ANTIBOT` | `no` | the challenge would break Livewire requests |
| `USE_MODSECURITY` | `yes` | targeted exceptions only (section 5) |

3. With the CrowdSec plugin, **after creating the service: Jobs -> `crowdsec-conf` -> Run.**

HSTS comes from BunkerWeb: keep `SECURITY_HSTS=false`. The `HttpOnly` flag that BunkerWeb adds to
`XSRF-TOKEN` has no effect (Livewire reads the CSRF token from the page).

With the BunkerWeb autoconf integration, the same settings go on the `folio-web` container as labels, in
`compose.local.yml` (run `bash install.sh --yes` once after creating it):

```yaml
services:
  web:
    labels:
      - "bunkerweb.SERVER_NAME=folio.example.com"
      - "bunkerweb.AUTO_LETS_ENCRYPT=yes"
      - "bunkerweb.USE_REVERSE_PROXY=yes"
      - "bunkerweb.REVERSE_PROXY_HOST=http://folio-web:8080"
      - "bunkerweb.REVERSE_PROXY_URL=/"
      - "bunkerweb.REVERSE_PROXY_WS=no"
      - "bunkerweb.MAX_CLIENT_SIZE=16m"
      - "bunkerweb.USE_ANTIBOT=no"
```

Without a reverse proxy at all, choose `standalone` exposure and put TLS in front yourself.

## 4. Checks after going live

```bash
curl -sI https://folio.example.com/       # 302 to /app, valid certificate
curl -sI http://folio.example.com/        # 301 to https (by the reverse proxy), no loop
curl -sI https://folio.example.com/app/login | grep -iE "strict-transport|content-security|x-frame|permissions|set-cookie"
cd /data/apps/folio
docker compose ps                                        # web healthy, scheduler and mariadb up
docker compose logs --tail=20 web                        # real client IPs, not the proxy network range
docker compose exec web php artisan schedule:list
docker compose exec web php artisan backup:run
```

In the browser (DevTools -> Network): at most one `Strict-Transport-Security`; Folio's CSP and
`X-Frame-Options: DENY`; Permissions-Policy with passkeys; cookies `Secure; HttpOnly;
SameSite=Lax`. Sign in with TOTP, then with a recovery code; save a form; upload a
10 MB file; preview the PDF of a proposal. Then **Settings -> E-mail**: SMTP account,
"Send a test e-mail", then actually send a quote (as long as nothing is entered, the dashboard
says so and nothing is sent).

## 5. Watch points with a firewall or intrusion banning (BunkerWeb example)

These apply to a proxy with a WAF and automatic bans; Caddy alone has none of them.

- **401/403/419 codes**: a failed login and a wrong MFA code answer 200 (Filament shows the error
  in the page); an expired session = 419, outside the codes counted by default
  (`BAD_BEHAVIOR_STATUS_CODES` = `400 401 403 404 405 429 444`). Repeated 403s (an accountant on a
  forbidden page) or 404s (dead links) can get an address banned.
- **CrowdSec**: in case of a ban, BunkerWeb interface -> CrowdSec -> Remove, or
  `docker exec crowdsec cscli decisions delete --ip <ip>`.
- **ModSecurity / AppSec**: probable false positives on `/livewire.../update` (HTML from the rich-text
  editor and blocks, Twig `{{ }}` / `{% %}` syntax of templates). On a 403 when saving: note the
  rule ID in the proxy logs, then add an exception limited to that URL and that rule.
  Never disable ModSecurity for the whole service.
- **Rate limiting**: autosave and document preview send bursts of Livewire requests. If 429s appear,
  add a looser limit for `^/livewire` (429s also count towards banning).
- **Country restriction**: someone abroad is blocked; keep a fallback access, for example an SSH tunnel to the troubleshooting port.

### API behind such a proxy

Only if the owner turns the API on (`docs/api.md`). The caller is a program: a bot challenge on
`/api/` blocks it, and its refused calls (401, 403, 404, 429) count towards automatic bans. Exempt
`/api/` from the bot challenge only; keep the firewall and the rate limits. Check with
`/api/v1/status` that `client_ip` is the caller's address and not the proxy's.

Two default settings of BunkerWeb get in the way; change them for the Folio service only:

- `ALLOWED_METHODS`: add `PATCH`, and `DELETE` if a program deletes missions or tasks
  (`GET|POST|HEAD|QUERY|PATCH|DELETE`). Without them, changes and deletions through the API are refused with a 405.
- `INTERCEPTED_ERROR_CODES`: keep `502 504` only. Otherwise the proxy replaces the JSON errors of the API (400, 401, 403,
  404, 413, 429, 503...) with an HTML page, and the program cannot tell why it was refused.

To check from outside, without a token: `curl -i -X PATCH -H "Content-Type: application/json" -d '{}' https://<domain>/api/v1/tasks/x`
must answer 401 with a JSON body.

## 6. Update, rollback, failed migration

Update: the command of section 2 with the new version, run as the same non-root user (commands and
version shown and approved beforehand). The pre-migration dump is automatic.

Rollback: `install.sh` of the old version (or `FOLIO_VERSION` in `.env`, then
`docker compose up -d`). If a migration was applied in the meantime, restore the dump first:

```bash
cd /data/apps/folio
docker compose stop web scheduler
gunzip -c storage/backups/pre-migrate/<file>.sql.gz | \
  docker compose exec -T mariadb sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE"'
```

If the version you return to has the API (command `folio:api:reset`), close it before
Folio is reachable again: after loading the dump and setting `FOLIO_VERSION` in `.env`, run
`docker compose run --rm web php artisan folio:api:reset`, and only then `docker compose up -d` or
`install.sh`.

Failed migration: the web container stops and writes `storage/backups/pre-migrate/MIGRATION-FAILED`
(version, date, dump taken just before). It then refuses to restart, without taking another dump, as
long as that file exists: restore the dump it names (above) or fix the cause, delete the
file, then run `docker compose up -d`. A deployed migration is never modified: fix it with
a new migration and a new version.

## 7. Inbound requests (website form, e-mails)

1. In Folio: **Settings -> E-mail** (SMTP account folio@), then **Settings -> Inbound e-mail**: tick
   "Poll the mailbox", keep "Use the sending account", "Test the connection". IMAP over SSL/TLS
   (993) only, certificate verified.
2. In your mail server, on **contact@**: a rule that **copies** every received message to **folio@**
   (contact@ stays intact, Folio does not have its password).
3. The website form does not need to change: Folio reads "Label: value" lines. Optional:
   declare it in "Website forms" (sender contact@, subject "Demande de contact").
4. Check: send a request from the website; it appears in **Prospection -> Inbound requests** within
   5 minutes (`docker compose exec web php artisan folio:inbound:fetch` to avoid waiting). Processed
   messages are filed in the mailbox's `Folio-Traite` folder, failed ones (over 2 MB or 3 failures)
   in `Folio-Echecs`.

(Settings are reached from the user menu; the interface is in French or English, chosen in each
user's profile.)

## 8. Backups

Every night the scheduler runs `backup:clean` (01:00), `backup:run` (01:30) and `backup:monitor`
(02:30); see `docs/backup-restore.md`. The `backups` disk is local at first (`storage/app/backups`);
switch to `backup-sftp` (a server other than the one that runs Folio) as soon as one is ready. Also back up the whole
installation folder (`.env` included) off the server.

## 9. Publishing a release (maintainer)

1. Merge into `main`, CI green.
2. `git tag -a vX.Y.Z -m "..." && git push origin vX.Y.Z`.
3. The `release.yml` workflow reruns `composer check` on MariaDB, builds and publishes the image
   `ghcr.io/lberrezoug/folio:X.Y.Z` (and `latest`), creates the GitHub Release with its notes and the
   install command, and keeps only the 3 latest image versions in the registry: keep your own copy of an older version if you may need to roll back to it.
