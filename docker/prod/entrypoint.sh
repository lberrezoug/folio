#!/bin/sh
# Folio container entrypoint.
#   web        nginx + PHP-FPM; waits for the database, dumps it if migrations are
#              pending, migrates, rebuilds the caches (only this container migrates)
#   scheduler  php artisan schedule:work (also drains the mail queue every minute)
#   artisan ...  any artisan command, e.g. "artisan folio:create-owner"
set -eu
cd /app

fail() { echo "folio: $*" >&2; exit 1; }

[ -n "${APP_KEY:-}" ] || fail "APP_KEY is empty: run install.sh or set it in .env"

prepare_storage() {
    (umask 077; mkdir -p storage/backups/pre-migrate)
    chmod 700 storage/backups storage/backups/pre-migrate
    for dir in app/private app/public app/backups framework/cache/data framework/sessions \
        framework/views framework/testing framework/mpdf logs fonts backups/pre-migrate; do
        mkdir -p "storage/$dir"
    done
}

wait_database() {
    tries=0
    until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "3306"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }' 2>/dev/null; do
        tries=$((tries + 1))
        [ "$tries" -lt 90 ] || fail "database ${DB_HOST:-?} not reachable"
        sleep 2
    done
}

# Dump before applying pending migrations (fresh install: nothing to dump). Kept
# private (umask 077) in storage/backups/pre-migrate, last 5 only.
# A failed migration leaves MIGRATION-FAILED naming the dump taken just before:
# the container then refuses to start (no restart loop, no new dump rotating the
# good one away) until the cause is fixed and the file is deleted.
migrate() {
    dir=storage/backups/pre-migrate
    marker="$dir/MIGRATION-FAILED"
    [ ! -f "$marker" ] || fail "a previous migration failed: see $marker (restore the dump it names, or fix the cause), then delete it"

    file="none (fresh install or nothing pending)"
    if php artisan migrate:status --no-ansi >/tmp/migrate-status 2>&1 && grep -q 'Pending' /tmp/migrate-status; then
        file="$dir/folio-$(date +%Y%m%d-%H%M%S)-before-${FOLIO_VERSION:-unknown}.sql.gz"
        echo "folio: pending migrations, dumping the database to $file"
        (
            umask 077
            set -o pipefail 2>/dev/null || true
            MYSQL_PWD="$DB_PASSWORD" mariadb-dump -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" \
                --single-transaction --routines --triggers --no-tablespaces "$DB_DATABASE" | gzip > "$file"
        ) || fail "pre-migration dump failed, migrations not applied"
        ls -1t "$dir"/*.sql.gz 2>/dev/null | tail -n +6 | xargs -r rm -f
    fi
    rm -f /tmp/migrate-status

    if ! php artisan migrate --force --no-interaction; then
        (umask 077; printf 'version: %s\ndate: %s\ndump before the migration: %s\n' \
            "${FOLIO_VERSION:-unknown}" "$(date)" "$file" > "$marker")
        fail "migration failed; dump taken before it: $file"
    fi
}

render_nginx() {
    real_ip=""
    set -f
    for range in $(echo "${TRUSTED_PROXIES:-}" | tr ',' ' '); do
        # Only IP addresses / CIDR ranges reach the nginx configuration.
        echo "$range" | grep -Eq '^[0-9A-Fa-f:.]+(/[0-9]{1,3})?$' || fail "invalid TRUSTED_PROXIES entry: $range"
        case "$range" in 0.0.0.0/0|::/0) fail "TRUSTED_PROXIES must not trust every address" ;; esac
        real_ip="${real_ip}    set_real_ip_from ${range};
"
    done
    set +f
    if [ -n "$real_ip" ]; then
        real_ip="${real_ip}    real_ip_header X-Forwarded-For;
    real_ip_recursive on;"
    fi
    mkdir -p /tmp/nginx
    awk -v block="$real_ip" '{ if ($0 ~ /@REAL_IP@/) print block; else print }' \
        /etc/folio/nginx.conf.template > /tmp/nginx/nginx.conf
}

# nginx and PHP-FPM side by side. If one of them stops, the other is stopped too
# and the container exits: Docker restarts it (restart: unless-stopped).
run_web() {
    php-fpm --nodaemonize --force-stderr &
    fpm=$!
    nginx -e /dev/stderr -c /tmp/nginx/nginx.conf -g 'daemon off;' &
    web=$!
    trap 'kill -TERM "$fpm" "$web" 2>/dev/null; wait; exit 0' TERM INT
    while kill -0 "$fpm" 2>/dev/null && kill -0 "$web" 2>/dev/null; do
        sleep 2
    done
    echo "folio: nginx or php-fpm stopped, exiting" >&2
    kill -TERM "$fpm" "$web" 2>/dev/null || true
    wait || true
    exit 1
}

mode="${1:-web}"
case "$mode" in
    web)
        prepare_storage
        wait_database
        migrate
        php artisan optimize --no-ansi
        render_nginx
        run_web
        ;;
    scheduler)
        prepare_storage
        wait_database
        php artisan optimize --no-ansi
        exec php artisan schedule:work --no-ansi
        ;;
    artisan)
        shift
        exec php artisan "$@"
        ;;
    *)
        exec "$@"
        ;;
esac
