#!/bin/bash
set -euo pipefail
cd /var/www/html

# Backend dan Laravel memakai database yang sama, tetapi nama variabelnya beda.
export DB_CONNECTION=pgsql
export DB_DATABASE="$DB_NAME"
export DB_USERNAME="$DB_USER"
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"

# Laravel butuh key 32 byte; nilai acak dari Render diubah ke format itu.
if [[ "$APP_KEY" != base64:* ]]; then
    APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
    export APP_KEY
fi

sed -i "s/__PORT__/${PORT:-10000}/" /etc/nginx/nginx.conf

# Hanya migrasi ini. Migrasi bawaan Laravel akan bentrok dengan tabel users milik backend.
php artisan migrate --force \
    --path=database/migrations/2026_12_27_000000_create_restaurant_settings_table.php
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

soto-api &
php-fpm &
nginx -g 'daemon off;' &

# Jika salah satu proses mati, hentikan container supaya Render memulai ulang.
trap 'kill $(jobs -p) 2>/dev/null || true' EXIT
trap 'exit 0' TERM INT
wait -n
exit 1
