#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════
#  ARMS — Production deployment (Hostinger / Linux)
#
#  Run from the project folder after pulling the latest code:
#      bash deploy.sh
#
#  deploy.bat is the Windows equivalent for a local Laragon machine.
#
#  Does NOT run migrate:fresh or db:seed — those wipe or overwrite data and
#  are run by hand, deliberately, when a rebuild is intended.
#
#  Hostinger hPanel → Advanced → Cron Jobs needs these two, every minute
#  (replace the path with this project's folder). Give PHP its full path:
#  a bare `php` there is /usr/bin/php, which cannot reach the database.
#
#    /opt/alt/php83/usr/bin/php /home/USER/domains/DOMAIN/public_html/artisan schedule:run
#    /opt/alt/php83/usr/bin/php /home/USER/domains/DOMAIN/public_html/artisan queue:work --stop-when-empty --tries=3 --backoff=60 --max-time=50
#
#  --stop-when-empty and --max-time matter: without them each minute's cron
#  starts another worker that never exits, and shared hosting soon kills the
#  account for too many processes.
# ══════════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")"

# On Hostinger, a typed `php` is an alias for PHP 8.3, but inside a script
# `php` is /usr/bin/php, which has no PostgreSQL driver ("could not find
# driver") and no proc_open. Put the PHP the cron jobs use first on the PATH,
# so php, composer and artisan all run on it. Where that folder does not exist
# (any other machine) the normal `php` is used. For another version:
#     PHP_DIR=/opt/alt/php84/usr/bin bash deploy.sh
PHP_DIR="${PHP_DIR:-/opt/alt/php83/usr/bin}"
if [ -x "$PHP_DIR/php" ]; then
    export PATH="$PHP_DIR:$PATH"
fi
echo "[ARMS] Using PHP $(php -r 'echo PHP_VERSION;') at $(command -v php)"

echo "[ARMS] Starting production deployment..."

echo "[1/6] Installing Composer dependencies (no dev)..."
# --no-scripts: on Hostinger, Composer runs without proc_open (plain `php`
# has it), so it cannot start `php artisan` itself after installing ("The
# Process class relies on proc_open"). The same artisan commands run directly
# below instead.
composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
# What Composer's skipped script does first: forget Laravel's saved package,
# provider and config lists. Otherwise they still name dev-only packages
# Composer just removed (e.g. Collision) and artisan stops with "Class ...
# not found" before it can rebuild them.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php
php artisan package:discover
php artisan storage:persistent

echo "[2/6] Running pending migrations..."
php artisan migrate --force --no-interaction

echo "[3/6] Clearing old caches..."
php artisan optimize:clear

echo "[4/6] Caching config, routes, views and events..."
php artisan optimize

echo "[5/6] Telling queue workers to pick up the new code..."
php artisan queue:restart

echo "[6/6] Ensuring the storage link exists..."
php artisan storage:link --force || true

echo "[ARMS] Deployment complete."
echo "  * Check storage/logs for boot errors."
echo "  * Failed emails, if any: php artisan queue:failed"
