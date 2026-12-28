#!/bin/bash
set -e

cd /var/www/html

mkdir -p storage/framework/sessions \
         storage/framework/views \
         storage/framework/cache/data \
         storage/logs \
         bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

if [ ! -f vendor/autoload.php ]; then
    composer install --no-dev --optimize-autoloader --no-interaction
fi

if [ ! -f public/build/manifest.json ] && [ -f package.json ]; then
    npm ci --no-audit --no-fund && npm run build
fi

if [ ! -L public/storage ]; then
    php artisan storage:link || true
fi

php artisan optimize || true

exec "$@"
