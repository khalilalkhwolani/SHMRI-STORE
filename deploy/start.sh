#!/bin/sh
set -eu
: "${APP_KEY:?APP_KEY is required}"
: "${DB_URL:?DB_URL is required}"
: "${PREVIEW_PASSWORD:?PREVIEW_PASSWORD is required}"
: "${PREVIEW_USER:=reviewer}"
if [ "${APP_ENV:-}" != production ] || [ "${STORE_MODE:-}" != inquiry ] || [ "${STORE_SALES_ENABLED:-}" != false ]; then
  echo 'This staging entrypoint requires production safety mode and sales disabled.' >&2
  exit 1
fi
umask 027
printf '%s\n' "$PREVIEW_PASSWORD" | htpasswd -Bic /etc/apache2/shmri-preview.htpasswd "$PREVIEW_USER" >/dev/null
chown root:www-data /etc/apache2/shmri-preview.htpasswd
chmod 640 /etc/apache2/shmri-preview.htpasswd
php artisan migrate --force
php artisan storage:link --force
chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
