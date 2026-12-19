#!/bin/sh
set -e

php artisan config:cache
php artisan route:cache
php artisan migrate --force

if [ "${SEED_DEMO_DATA:-false}" = "true" ] && [ "$(php artisan tinker --execute='echo App\Models\Organisation::count();')" = "0" ]; then
    php artisan db:seed --force
fi

exec "$@"
