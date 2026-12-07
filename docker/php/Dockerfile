# PHP-FPM 8.4 for Folio in development (compose.yml). Production image: docker/prod/Dockerfile.
FROM php:8.4-fpm-alpine

COPY --from=mlocati/php-extension-installer:2.9 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath gd intl pdo_mysql zip opcache

# mariadb-dump for spatie/laravel-backup (database dumps); bash to run dist/install.sh in its tests.
RUN apk add --no-cache mariadb-client bash
COPY mariadb-client.cnf /etc/my.cnf.d/folio-client.cnf

COPY conf.d/folio.ini /usr/local/etc/php/conf.d/zz-folio.ini

COPY --from=composer:2.10 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
