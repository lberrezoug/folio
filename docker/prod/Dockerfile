# Production image of Folio: nginx + PHP-FPM, code and dependencies included.
# Built by .github/workflows/release.yml (ghcr.io/lberrezoug/folio:<version>);
# installed with dist/install.sh, see docs/deployment.md.

FROM php:8.4-fpm-alpine AS base
COPY --from=mlocati/php-extension-installer:2.9 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath gd intl pdo_mysql zip opcache
# nginx serves the app (PHP-FPM behind it); mariadb-dump makes the backups and
# the pre-migration dumps.
RUN apk add --no-cache nginx mariadb-client
COPY docker/php/conf.d/folio.ini /usr/local/etc/php/conf.d/zz-folio.ini
COPY docker/php/mariadb-client.cnf /etc/my.cnf.d/folio-client.cnf
# PHP-FPM only on the loopback (the official image listens on all interfaces):
# no other container of the proxy network can speak FastCGI to it.
RUN printf '[www]\nlisten = 127.0.0.1:9000\n' > /usr/local/etc/php-fpm.d/zz-folio.conf

FROM base AS build
COPY --from=composer:2.10 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
# No database at build time: an in-memory SQLite keeps the boot quiet.
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan package:discover \
    && DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan filament:assets \
    && rm -rf storage/framework/views/*.php storage/logs/*.log

# Panel theme (Tailwind/Vite): Node exists only in this build stage, never in the
# final image nor on the servers.
FROM node:22.12.0-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=build /app /app
RUN npm run build

FROM base
ARG FOLIO_VERSION=dev
LABEL org.opencontainers.image.source="https://github.com/lberrezoug/folio" \
      org.opencontainers.image.title="Folio" \
      org.opencontainers.image.version="${FOLIO_VERSION}"
ENV FOLIO_VERSION=${FOLIO_VERSION}
RUN echo "$FOLIO_VERSION" | grep -Eq '^[0-9A-Za-z.-]+$' || { echo "invalid FOLIO_VERSION" >&2; exit 1; }
WORKDIR /app
# Code owned by root and read-only for the runtime user; only storage/ (volume)
# and bootstrap/cache (rebuilt at start) are writable.
COPY --from=build /app /app
COPY --from=assets /app/public/build /app/public/build
RUN chmod -R a+rX,go-w /app && chmod 1777 /app/bootstrap/cache \
    && mkdir -p /etc/folio /opt/folio
COPY docker/prod/entrypoint.sh /usr/local/bin/folio-entrypoint
COPY docker/prod/nginx.conf.template /etc/folio/
COPY dist/ /opt/folio/
RUN chmod 755 /usr/local/bin/folio-entrypoint /opt/folio/install.sh \
    && sed -i "s/^FOLIO_DEFAULT_VERSION=.*/FOLIO_DEFAULT_VERSION=\"${FOLIO_VERSION}\"/" /opt/folio/install.sh
USER www-data
EXPOSE 8080
ENTRYPOINT ["folio-entrypoint"]
CMD ["web"]
