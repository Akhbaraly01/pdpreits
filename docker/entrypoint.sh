#!/bin/sh
# Container entrypoint for PRPIEIS.
#
# 1. Binds Apache to the port the platform hands us ($PORT, Render uses 10000).
# 2. Prepares writable storage directories.
# 3. Optionally runs database migrations (RUN_MIGRATIONS=true).
# 4. Caches configuration, routes and views for production.
#
# Nothing here writes secrets to stdout: only the resolved port and the
# migration mode are echoed.

set -eu

PORT="${PORT:-10000}"
export PORT

echo "[entrypoint] starting PRPIEIS on port ${PORT}"

# --- 1. Apache listens on $PORT -------------------------------------------
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf
a2enconf servername >/dev/null 2>&1 || true

# --- 2. Writable storage ---------------------------------------------------
mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Public symlink for candidate photos / party logos (safe to re-run).
php artisan storage:link >/dev/null 2>&1 || true

# --- 3. Optional migrations ------------------------------------------------
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "[entrypoint] running pending migrations"
    php artisan migrate --force --no-interaction
fi

# --- 3a. Optional registered-voter correction --------------------------------
# Syncs per-polling-unit registered voters (and ward/box rollups) from the
# committed INEC-derived CSV. Idempotent: after the first run almost every
# row already matches, so restarts only re-verify the file.
if [ "${RUN_REGISTERED_VOTERS_SYNC:-false}" = "true" ]; then
    echo "[entrypoint] syncing registered voters per polling unit"
    php artisan inec:sync-registered-voters --no-interaction
fi

# --- 3b. Optional Bauchi governorship scenario demo data -------------------
# The seeder is idempotent: it skips when the eligible polling units already
# have DEMO-BAUCHI scenario submissions, and it never touches real submissions.
if [ "${RUN_BAUCHI_SCENARIO_SEEDER:-false}" = "true" ]; then
    echo "[entrypoint] ensuring Bauchi governorship scenario demo data"
    php artisan db:seed --class=BauchiGovernorshipScenarioSeeder --force --no-interaction
fi

# --- 4. Production caches --------------------------------------------------
# Cleared first so a stale cache from a previous release cannot survive.
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "[entrypoint] ready"

exec "$@"
