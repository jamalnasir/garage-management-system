#!/bin/sh
set -e

# Settings come from the environment, so they are read once at start-up
# and cached for every request after that.
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Only the app container migrates; the scheduler starts from the same image
# and must not race it.
if [ "$1" = "php-fpm" ] && [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
    php artisan migrate --force
fi

exec "$@"
