#!/bin/sh
# Container entrypoint for PDPRETS.
#
# 1. Binds Apache to the port the platform hands us ($PORT, Render uses 10000).
# 2. Prepares writable storage directories.
# 3. Optionally runs database migrations (RUN_MIGRATIONS=true).
# 4. Caches configuration, routes and views for production.
#
# Nothing here writes secrets to stdout: only the resolved port and the
# migration mode are echoed.

set -eu

PORT="${PORT:-2027}"
export PORT

echo "[entrypoint] starting PDPRETS on port ${PORT}"

# --- 1. Apache listens on $PORT -------------------------------------------
# Writes are best-effort: on Hugging Face Spaces the container runs as
# UID 1000 and cannot edit Apache's own config files. In that case Apache is
# started on the port baked into the image (sed at build time) and
# Apache's APACHE_RUN_USER/APACHE_RUN_GROUP carry the unprivileged user.
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf 2>/dev/null || true
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf 2>/dev/null || true
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf 2>/dev/null || true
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
# Best-effort: as UID 1000 the chown fails but the directories already
# belong to the app user, and the chmod keeps them writable by the web user.
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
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

# --- 3c. Optional full demo seed -------------------------------------------
# Runs the complete DatabaseSeeder (users, geography, elections, APM
# collation demo chain, content, polls) on a fresh database. All seeders are
# firstOrCreate/updateOrCreate based, so restarts do not duplicate rows.
# Demo data stays hidden unless APP_DEMO_MODE=true.
if [ "${RUN_FULL_SEEDER:-false}" = "true" ]; then
    echo "[entrypoint] seeding demo data (DatabaseSeeder)"
    php artisan db:seed --force --no-interaction
fi

# --- 4. Production caches --------------------------------------------------
# Cleared first so a stale cache from a previous release cannot survive.
# route:cache is deliberately skipped: routes/web.php registers closure
# routes, which cannot be serialized and would crash the container.
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache
php artisan view:cache
php artisan event:cache

echo "[entrypoint] ready"

exec "$@"
