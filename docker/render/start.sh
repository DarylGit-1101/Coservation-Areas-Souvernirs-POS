#!/bin/sh
set -e

export PORT="${PORT:-10000}"

# Render Nginx config with the active Render $PORT
envsubst '${PORT}' < /etc/nginx/http.d/default.conf.template > /etc/nginx/http.d/default.conf

# Ensure public storage symlink and production caches
php artisan storage:link --quiet || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:cache-components

# Optional: set RUN_MIGRATIONS=true on Render to auto-migrate Neon on deploy
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

# Start PHP-FPM in background and Nginx in foreground
php-fpm -D
exec nginx -g "daemon off;"
