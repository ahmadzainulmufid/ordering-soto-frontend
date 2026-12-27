#!/bin/bash
set -euo pipefail
cd /var/www/html

# Backend dan Laravel memakai database yang sama, tetapi nama variabelnya beda.
export DB_CONNECTION=pgsql
export DB_DATABASE="$DB_NAME"
export DB_USERNAME="$DB_USER"

# Berkas yang dibuat saat start ditaruh di /tmp.
export APP_CONFIG_CACHE=/tmp/laravel-config.php
php artisan config:cache
chmod 644 "$APP_CONFIG_CACHE"
sed "s/__PORT__/${PORT:-80}/" /etc/nginx/soto.conf > /tmp/nginx.conf

# Jika salah satu proses mati, hentikan container supaya dimulai ulang.
trap 'kill $(jobs -p) 2>/dev/null || true' EXIT
trap 'exit 0' TERM INT

soto-api &
api=$!
php-fpm &

# API baru membuka port setelah database terhubung. Tunggu dulu sebelum menerima pengunjung.
for _ in $(seq 1 100); do
    (exec 3<>"/dev/tcp/127.0.0.1/${APP_PORT:-8080}") 2>/dev/null && break
    kill -0 "$api" 2>/dev/null || { echo "soto-api gagal start" >&2; exit 1; }
    sleep 0.2
done

nginx -c /tmp/nginx.conf -g 'daemon off;' &
wait -n
exit 1
