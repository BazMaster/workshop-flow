# PHP with the extensions the API needs. Everything else builds on it.
FROM dunglas/frankenphp:1-php8.5-bookworm AS php
RUN install-php-extensions pdo_pgsql pcntl \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/workshop.ini"
WORKDIR /app

# Tools for tests and static analysis. Used by compose.dev.yml only.
FROM php AS dev
RUN install-php-extensions pcov @composer \
    && apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
# Tests are one long PHP process, and reading files from a mounted folder is slow on Windows.
RUN echo "opcache.enable_cli=1" > "$PHP_INI_DIR/conf.d/dev.ini"
ENV COMPOSER_CACHE_DIR=/composer-cache

FROM dev AS vendor
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY api/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative

FROM node:24-bookworm-slim AS web
WORKDIR /web
COPY web/package.json web/package-lock.json ./
RUN npm ci --ignore-scripts
COPY web/ ./
RUN npm run build

# The image that runs: the API, the web files and Reverb.
FROM php AS app
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/*.sh /usr/local/bin/
COPY --from=vendor /app /app
COPY --from=web /web/.output/public /srv/web
RUN chmod +x /usr/local/bin/*.sh \
    && useradd --uid 1000 workshop \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /data/uploads storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && chown -R workshop:workshop /data /config storage bootstrap/cache
USER workshop
ENTRYPOINT ["with-secrets.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
