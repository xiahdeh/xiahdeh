# syntax=docker/dockerfile:1.7
#
# Image of the Laravel site (web server; the scheduler runs in the same container when RUN_SCHEDULER=true: no queue worker yet).
# Built on the VPS by the root docker-compose.yml:  docker compose build site
#
# The code is baked in /opt/release and copied to /app, a VOLUME, by the entrypoint when this image holds a newer release than
# the volume: that is how an update installed from Administration > System (a signed ZIP) survives a restart, while a new image
# still deploys. The engine (api/) has no such mechanism: it is rebuilt and redeployed.

ARG PHP_VERSION=8.4

# ---------------------------------------------------------------- base: PHP + extensions
FROM dunglas/frankenphp:1-php${PHP_VERSION}-bookworm AS base

RUN install-php-extensions gd intl opcache zip

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-xiahdeh.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile

WORKDIR /app

# ---------------------------------------------------------------- build: Composer + published assets
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" DB_CONNECTION=sqlite DB_DATABASE=":memory:" XIAHDEH_CSP=false \
    && php artisan package:discover --ansi \
    && php artisan xiahdeh:assets \
    && rm -rf tests docker/php.ini database/database.sqlite \
    # release.json is what makes this copy "installed" for the update system (a copy without it never updates itself); its id is the shared version.
    && printf '{"id":"%s","type":"minor","built_at":"%s","audit":null}' "$(tr -d '[:space:]' < VERSION)" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > release.json

# ---------------------------------------------------------------- runtime
FROM base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_NAME=:8080 \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/storage/database/database.sqlite \
    RUN_MIGRATIONS=false \
    RUN_SCHEDULER=false

COPY --from=build /app /opt/release
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

# /app is the volume with the live code (filled by the entrypoint); /app/storage is a second volume that keeps the SQLite database,
# the logs, the caches and the update files between deployments. Both keep the owner of these folders when Docker first fills them.
RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p /app/storage/database /app/storage/framework/cache /app/storage/framework/sessions /app/storage/framework/views /app/storage/logs /data/caddy /config/caddy \
    && chown -R www-data:www-data /app /data /config

VOLUME /app

USER www-data
EXPOSE 8080

# The first start also copies the code to the volume (a few thousand files): allow for it.
HEALTHCHECK --interval=30s --timeout=5s --start-period=90s --retries=3 \
    # The Host header must be the site's own host, or the trusted-hosts middleware answers 400.
    CMD curl -fsS -H "Host: $(echo "$APP_URL" | sed -E 's#^https?://##; s#[/:].*##')" http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]