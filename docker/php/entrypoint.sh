#!/bin/sh
set -e

# Only the web container prepares the project. Anything else, such as the
# scheduler, waits for it to finish instead of racing it.
if [ "$1" != "php-fpm" ]; then
    until [ -f vendor/autoload.php ] && grep -q '^APP_KEY=base64:' .env 2>/dev/null; do
        sleep 2
    done

    exec "$@"
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --ansi
fi

php artisan migrate --force --ansi

exec "$@"
