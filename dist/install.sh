#!/usr/bin/env bash
# Folio installer and updater. Run it on the server as the user that will own the
# files (member of the "docker" group). Nothing is installed on the host: Docker only.
#
#   docker run --rm --entrypoint cat ghcr.io/lberrezoug/folio:<version> /opt/folio/install.sh > install.sh
#   bash install.sh           questions; Enter keeps the value in brackets
#   bash install.sh --yes     no questions: current/default values, or FOLIO_* variables
#
# First install and update are the same command: an existing .env is reused (its
# answers become the defaults, its secrets are kept). Only FOLIO_VERSION changes
# when the script comes from a newer image.
set -euo pipefail

FOLIO_DEFAULT_VERSION="dev"   # set at image build time
IMAGE_REPO="${FOLIO_IMAGE_REPO:-ghcr.io/lberrezoug/folio}"
ASSUME_YES=0
[ "${1:-}" = "--yes" ] && ASSUME_YES=1

say()  { printf '%s\n' "$*"; }
fail() { printf 'Error: %s\n' "$*" >&2; exit 1; }

# ask VAR "Question" "default" : environment variable > existing .env > default.
ask() {
    local var=$1 question=$2 default=$3 answer=""
    if [ -n "${!var:-}" ]; then default=${!var}; fi
    if [ "$ASSUME_YES" -eq 1 ]; then
        printf -v "$var" '%s' "$default"
        return
    fi
    read -r -p "$question [$default]: " answer
    printf -v "$var" '%s' "${answer:-$default}"
}

# ask_required VAR "Question" "what to do in --yes mode" : no default value. An answer is
# mandatory: from the environment, from the existing .env (then it is the default), or typed.
ask_required() {
    local var=$1 question=$2 hint=$3 answer=""
    if [ -n "${!var:-}" ]; then
        ask "$var" "$question" "${!var}"
        return
    fi
    [ "$ASSUME_YES" -eq 0 ] || fail "$hint"
    while [ -z "$answer" ]; do
        read -r -p "$question: " answer
    done
    printf -v "$var" '%s' "$answer"
}

env_get() { # key -> value from $ENV_FILE (quotes removed), empty if absent
    [ -f "$ENV_FILE" ] || return 0
    awk -v k="$1" 'index($0, k "=") == 1 { v = substr($0, length(k) + 2); gsub(/^"|"$/, "", v); print v; exit }' "$ENV_FILE"
}

env_set() { # key value : replace the line or append it
    local key=$1 value=$2 tmp
    # Values go through the environment, not awk -v: no escape processing, not visible in ps.
    case "$value" in *$'\n'*|*$'\r'*) fail "invalid value for $key" ;; esac
    tmp=$(mktemp "$INSTALL_DIR/.env.XXXXXX")
    FOLIO_K="$key" FOLIO_V="$value" awk '
        BEGIN { k = ENVIRON["FOLIO_K"]; v = ENVIRON["FOLIO_V"] }
        index($0, k "=") == 1 { print k "=" v; done = 1; next }
        { print }
        END { if (!done) print k "=" v }' "$ENV_FILE" > "$tmp"
    chmod 600 "$tmp"
    mv "$tmp" "$ENV_FILE"
}

# check VAR regex message : every answer is validated before it reaches .env,
# compose or the nginx configuration.
check() {
    local var=$1 regex=$2 message=$3
    [[ "${!var}" =~ $regex ]] || fail "$message: ${!var}"
}
NAME_RE='^[A-Za-z0-9][A-Za-z0-9_.-]{0,62}$'
PORT_RE='^[0-9]{1,5}$'
RANGE_RE='^[0-9A-Fa-f:.]+(/[0-9]{1,3})?(,[0-9A-Fa-f:.]+(/[0-9]{1,3})?)*$'

secret() { # 32 random alphanumeric characters
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-32
    else
        head -c 64 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | cut -c1-32
    fi
}

# --- Prerequisites ---------------------------------------------------------------
# As root, the containers would run as UID 0 and the registry login of the owner would not apply.
[ "$(id -u)" -ne 0 ] || fail "do not run as root: run as the user that owns the installation (e.g. su - deploy)."
command -v docker >/dev/null 2>&1 || fail "Docker not found."
docker compose version >/dev/null 2>&1 || fail "the docker compose plugin was not found."
docker info >/dev/null 2>&1 || fail "this user cannot use Docker (member of the docker group?)."

say "Folio installation / update"
say ""

# --- Directory ---------------------------------------------------------------------
FOLIO_DIR="${FOLIO_DIR:-}"
ask FOLIO_DIR "Installation folder" "/data/apps/folio"
check FOLIO_DIR '^/[A-Za-z0-9_./-]+$' "invalid folder (absolute path expected)"
INSTALL_DIR=$FOLIO_DIR
if ! mkdir -p "$INSTALL_DIR" 2>/dev/null || [ ! -w "$INSTALL_DIR" ]; then
    fail "cannot write to $INSTALL_DIR. As root: mkdir -p $INSTALL_DIR && chown $(id -u):$(id -g) $INSTALL_DIR"
fi
ENV_FILE="$INSTALL_DIR/.env"
UPDATE=0
[ -f "$ENV_FILE" ] && UPDATE=1

# Previous answers become the defaults.
for key in FOLIO_DOMAIN FOLIO_MODE FOLIO_PROXY_NETWORK FOLIO_PROXY_SUBNET FOLIO_WEB_CONTAINER \
    FOLIO_HTTP_PORT FOLIO_BIND_ADDR FOLIO_DEBUG_PORT BACKUP_NOTIFY_MAIL; do
    if [ -z "${!key:-}" ] && [ "$UPDATE" -eq 1 ]; then
        printf -v "$key" '%s' "$(env_get "$key")"
    fi
done

# --- Questions ---------------------------------------------------------------------
ask FOLIO_DOMAIN "Domain" "folio.example.com"
check FOLIO_DOMAIN '^[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)+$' "invalid domain"

say "Exposure: proxy = behind a reverse proxy running in Docker (Caddy, Traefik, Nginx Proxy Manager,"
say "                  BunkerWeb...) that provides HTTPS;"
say "          standalone = port published on the host, HTTPS provided elsewhere."
ask FOLIO_MODE "Exposure (proxy/standalone)" "proxy"

compose_file="compose.yml"
if [ "$FOLIO_MODE" = "proxy" ]; then
    if [ -z "${FOLIO_PROXY_NETWORK:-}" ] && [ "$ASSUME_YES" -eq 0 ]; then
        say ""
        say "The reverse proxy must already be running, on a Docker network that Folio will join."
        say "Docker networks on this server:"
        docker network ls --format '{{.Name}}' | grep -vE '^(bridge|host|none)$' | sed 's/^/  /' || say "  (none yet: start your reverse proxy first)"
    fi
    ask_required FOLIO_PROXY_NETWORK "Name of the Docker network of your reverse proxy" \
        "set FOLIO_PROXY_NETWORK to the name of the Docker network of your reverse proxy (docker network ls)."
    check FOLIO_PROXY_NETWORK "$NAME_RE" "invalid network name"
    docker network inspect "$FOLIO_PROXY_NETWORK" >/dev/null 2>&1 \
        || fail "network $FOLIO_PROXY_NETWORK does not exist: start the reverse proxy first, or check the name (docker network ls)."
    detected=$(docker network inspect "$FOLIO_PROXY_NETWORK" --format '{{range .IPAM.Config}}{{.Subnet}} {{end}}' | awk '{print $1}')
    say "Trusted range: the addresses allowed to pass on the real client IP"
    say "(the whole proxy network, or the proxy's fixed IP as /32 to trust it alone)."
    if [ -n "$detected" ]; then
        ask FOLIO_PROXY_SUBNET "Trusted range" "$detected"
    else
        ask_required FOLIO_PROXY_SUBNET "Trusted range (subnet of that network)" \
            "set FOLIO_PROXY_SUBNET to the subnet of the proxy network (docker network inspect $FOLIO_PROXY_NETWORK)."
    fi
    check FOLIO_PROXY_SUBNET "$RANGE_RE" "invalid range (e.g. 192.0.2.0/24)"
    case "$FOLIO_PROXY_SUBNET" in *0.0.0.0/0*|*::/0*) fail "the range must not cover every address" ;; esac
    ask FOLIO_WEB_CONTAINER "Web container name (proxy target)" "folio-web"
    check FOLIO_WEB_CONTAINER "$NAME_RE" "invalid container name"
    ask FOLIO_DEBUG_PORT "Troubleshooting port on 127.0.0.1 (none = disabled)" "8080"
    [ "$FOLIO_DEBUG_PORT" = "none" ] || check FOLIO_DEBUG_PORT "$PORT_RE" "invalid port"
    trusted=$FOLIO_PROXY_SUBNET
    compose_file="$compose_file:compose.proxy.yml"
    if [ -n "$FOLIO_DEBUG_PORT" ] && [ "$FOLIO_DEBUG_PORT" != "none" ]; then
        compose_file="$compose_file:compose.debug.yml"
    fi
elif [ "$FOLIO_MODE" = "standalone" ]; then
    ask FOLIO_HTTP_PORT "Port published on the host" "8080"
    check FOLIO_HTTP_PORT "$PORT_RE" "invalid port"
    say "Listen address: 127.0.0.1 = reachable from the server only (local HTTPS proxy);"
    say "0.0.0.0 = every interface (plain HTTP, Docker bypasses the host firewall)."
    ask FOLIO_BIND_ADDR "Listen address" "127.0.0.1"
    check FOLIO_BIND_ADDR '^[0-9A-Fa-f:.]+$' "invalid address"
    ask FOLIO_PROXY_SUBNET "Trusted range of the HTTPS proxy (none = no proxy)" "none"
    trusted=$FOLIO_PROXY_SUBNET
    [ "$trusted" = "none" ] && trusted=""
    [ -z "$trusted" ] || check FOLIO_PROXY_SUBNET "$RANGE_RE" "invalid range"
    compose_file="$compose_file:compose.standalone.yml"
else
    fail "unknown exposure: $FOLIO_MODE (proxy or standalone)."
fi

# Optional local additions (reverse proxy labels...), kept across updates.
if [ -f "$INSTALL_DIR/compose.local.yml" ]; then
    compose_file="$compose_file:compose.local.yml"
    say "compose.local.yml found: added to the configuration."
fi

FOLIO_VERSION="${FOLIO_VERSION:-}"
ask FOLIO_VERSION "Version" "$FOLIO_DEFAULT_VERSION"
check FOLIO_VERSION '^[0-9A-Za-z.-]+$' "invalid version"
ask BACKUP_NOTIFY_MAIL "E-mail address for backup alerts (none = no alerts)" "none"
[ "$BACKUP_NOTIFY_MAIL" = "none" ] || check BACKUP_NOTIFY_MAIL '^[^[:space:]@]+@[A-Za-z0-9.-]+$' "invalid e-mail address"

image="$IMAGE_REPO:$FOLIO_VERSION"

# --- Files ---------------------------------------------------------------------------
say ""
say "Image $image"
docker image inspect "$image" >/dev/null 2>&1 || docker pull "$image" >/dev/null \
    || fail "image $image not found: check the version (FOLIO_VERSION) and that this server can reach the registry."

for file in compose.yml compose.proxy.yml compose.standalone.yml compose.debug.yml; do
    docker run --rm --entrypoint cat "$image" "/opt/folio/$file" > "$INSTALL_DIR/$file"
done

if [ "$UPDATE" -eq 0 ]; then
    umask 077
    docker run --rm --entrypoint cat "$image" /opt/folio/env.example > "$ENV_FILE"
    chmod 600 "$ENV_FILE"
    env_set APP_KEY "base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
    env_set DB_PASSWORD "$(secret)"
    env_set BACKUP_ARCHIVE_PASSWORD "$(secret)"
    env_set MAIL_FROM_ADDRESS "folio@$FOLIO_DOMAIN"
fi

env_set FOLIO_VERSION "$FOLIO_VERSION"
env_set FOLIO_UID "$(id -u)"
env_set FOLIO_GID "$(id -g)"
env_set FOLIO_MODE "$FOLIO_MODE"
env_set FOLIO_DOMAIN "$FOLIO_DOMAIN"
env_set FOLIO_WEB_CONTAINER "${FOLIO_WEB_CONTAINER:-folio-web}"
env_set FOLIO_PROXY_NETWORK "${FOLIO_PROXY_NETWORK:-}"
env_set FOLIO_PROXY_SUBNET "${FOLIO_PROXY_SUBNET:-}"
env_set FOLIO_HTTP_PORT "${FOLIO_HTTP_PORT:-}"
env_set FOLIO_BIND_ADDR "${FOLIO_BIND_ADDR:-}"
env_set FOLIO_DEBUG_PORT "${FOLIO_DEBUG_PORT:-}"
env_set COMPOSE_FILE "$compose_file"
env_set APP_URL "https://$FOLIO_DOMAIN"
env_set TRUSTED_PROXIES "$trusted"
[ "$BACKUP_NOTIFY_MAIL" = "none" ] && BACKUP_NOTIFY_MAIL=""
env_set BACKUP_NOTIFY_MAIL "$BACKUP_NOTIFY_MAIL"

mkdir -p "$INSTALL_DIR/storage" "$INSTALL_DIR/data/mariadb"

# --- Start ---------------------------------------------------------------------------
cd "$INSTALL_DIR"
say "Starting (an update first dumps the database when migrations are pending)..."
docker compose up -d --remove-orphans

web=$(env_get FOLIO_WEB_CONTAINER)
for _ in $(seq 1 90); do
    state=$(docker inspect --format '{{.State.Health.Status}}' "$web" 2>/dev/null || echo starting)
    [ "$state" = "healthy" ] && break
    [ "$state" = "unhealthy" ] && fail "container $web is unhealthy: docker compose logs web"
    sleep 2
done
[ "$state" = "healthy" ] || fail "container $web is not ready: docker compose logs web"

say ""
say "Folio $FOLIO_VERSION is running in $INSTALL_DIR."
if [ "$UPDATE" -eq 0 ]; then
    say ""
    say "Next steps:"
    say "  1. Create the owner account:"
    say "     cd $INSTALL_DIR && docker compose exec web php artisan folio:create-owner"
    say "  2. Store the backup password offline:"
    say "     grep BACKUP_ARCHIVE_PASSWORD $ENV_FILE"
fi
if [ "$FOLIO_MODE" = "proxy" ]; then
    say ""
    say "Reverse proxy: forward https://$FOLIO_DOMAIN to http://$web:8080 (Docker network $FOLIO_PROXY_NETWORK)."
    say "  It must pass X-Forwarded-For, X-Forwarded-Proto and X-Forwarded-Host, accept request"
    say "  bodies of 16 MB and not cache /app or /livewire. Examples (Caddy, BunkerWeb): see"
    say "  docs/deployment.md in the Folio repository."
    if [ -n "${FOLIO_DEBUG_PORT:-}" ] && [ "$FOLIO_DEBUG_PORT" != "none" ]; then
        say "Troubleshooting: ssh -L $FOLIO_DEBUG_PORT:127.0.0.1:$FOLIO_DEBUG_PORT <server>, then http://127.0.0.1:$FOLIO_DEBUG_PORT/app/login"
    fi
fi
say "E-mail: configure it in Folio, Settings > E-mail (nothing is sent before)."
