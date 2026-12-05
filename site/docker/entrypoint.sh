#!/bin/sh
# Container start-up: code on the volume, SQLite file, optional migrations, framework caches, the scheduler, then the real command.
set -e

cd /app

# --- 1. The code lives on a volume (/app), so that an update installed from Administration > System (a signed ZIP) survives a
# restart. The image carries its own copy in /opt/release; it replaces the volume's code only when it is a NEW image (not the
# one already applied) holding a NEWER release: an update installed from the Administration, or a rollback, is never undone by a
# plain restart. FORCE_CODE_SYNC=true applies the image's code whatever the volume holds (the storage folder is never touched).
image_release="$(tr -d '[:space:]' < /opt/release/VERSION)"
volume_release="$(tr -d '[:space:]' < /app/VERSION 2>/dev/null || true)"
applied_image="$(tr -d '[:space:]' < /app/.image-release 2>/dev/null || true)"
newest="$(printf '%s\n%s\n' "$image_release" "${volume_release:-0}" | sort -V | tail -n 1)"

if [ -z "$volume_release" ] || [ "${FORCE_CODE_SYNC:-false}" = "true" ] \
    || { [ "$image_release" != "$applied_image" ] && [ "$newest" = "$image_release" ]; }; then
    echo "Code: applying release $image_release from the image (the volume had: ${volume_release:-nothing})"
    find /app -mindepth 1 -maxdepth 1 ! -name storage -exec rm -rf {} +
    (cd /opt/release && tar -cf - --exclude=./storage .) | tar -xf - -C /app
fi
printf '%s\n' "$image_release" > /app/.image-release

mkdir -p "$(dirname "$DB_DATABASE")"
[ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

# Stops the start-up (and so the deployment) when a module failed to load.
php artisan xiahdeh:modules >/dev/null

php artisan optimize --no-interaction

# --- 2. The scheduler: Laravel's own "cron", once a minute, from inside the container (heartbeat, update check and installer).
if [ "${RUN_SCHEDULER:-false}" = "true" ]; then
    (
        while true; do
            php artisan schedule:run --no-interaction --quiet || true
            seconds="$(date +%S | sed 's/^0*//')"
            sleep $((60 - ${seconds:-0}))
        done
    ) &
fi

exec "$@"
