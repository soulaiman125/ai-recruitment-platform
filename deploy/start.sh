#!/bin/sh
set -eu
if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi
if [ -z "${APP_KEY:-}" ]; then
    : "${APP_SECRET:?Missing application secret}"
    APP_KEY=$(php -r 'echo "base64:", base64_encode(hash("sha256", getenv("APP_SECRET"), true));')
    export APP_KEY
fi
php artisan migrate --force --no-interaction
php artisan db:seed --class=RoleSeeder --force --no-interaction
if [ "${RENDER_EXTERNAL_URL:-}" = "https://recruitai-preview-03j1.onrender.com" ]; then
    php artisan db:seed --class=PreviewJobsSeeder --force --no-interaction
fi
exec apache2-foreground
