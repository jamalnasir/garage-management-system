FROM php:8.6-fpm-alpine AS base

# Extra root certificates, for networks where HTTPS is inspected by a proxy
# or antivirus. The directory is empty unless you put .crt files in it.
COPY docker/certs/ /usr/local/share/ca-certificates/
RUN update-ca-certificates

RUN apk add --no-cache icu-libs libjpeg-turbo libpng libzip oniguruma unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libjpeg-turbo-dev libpng-dev libzip-dev oniguruma-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring intl zip bcmath pcntl gd \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html


FROM base AS dev

ENV COMPOSER_HOME=/tmp/composer

COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

# Composer packages live in a named volume rather than on the host mount,
# which is slow on Windows and macOS. The volume takes its permissions from
# this directory, and the container runs as the host user.
RUN mkdir -p vendor && chmod 1777 vendor

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]


FROM node:lts-alpine AS node

COPY docker/certs/ /usr/local/share/ca-certificates/
RUN cat /usr/local/share/ca-certificates/*.crt > /etc/ssl/extra-ca.pem 2>/dev/null || true
ENV NODE_EXTRA_CA_CERTS=/etc/ssl/extra-ca.pem

WORKDIR /var/www/html


# ---- Production ----------------------------------------------------------
# Three stages: PHP packages, compiled assets, then the image that runs.
# Build with: docker compose -f compose.production.yaml build

FROM base AS vendor

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader


FROM node AS assets

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

# The stylesheet is built from the class names used in the views, and from
# the pagination views that ship with the framework.
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN npm run build


FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/production-entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && mkdir -p storage/app/private storage/app/backups storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]


# The web server, with the public files baked in so it needs no shared volume.
FROM nginx:stable-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/html/public /var/www/html/public
