#!/bin/sh
set -eu
: "${APP_KEY:?APP_KEY is required}"
: "${DB_URL:?DB_URL is required}"
if [ "${APP_ENV:-}" != production ] || [ "${STORE_MODE:-}" != catalog ] || [ "${STORE_SALES_ENABLED:-}" != false ]; then
  echo 'This staging entrypoint requires production safety mode and sales disabled.' >&2
  exit 1
fi
umask 027
php artisan migrate --force
if [ -n "${INITIAL_OWNER_EMAIL:-}" ] || [ -n "${INITIAL_OWNER_PASSWORD:-}" ]; then
  php artisan shmri:create-admin --initial-from-env --no-interaction
fi
php artisan storage:link --force
chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
