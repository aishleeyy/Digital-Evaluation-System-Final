#!/bin/sh
set -eu

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs public/booths
chown -R www-data:www-data storage bootstrap/cache public/booths

php artisan migrate --force
php artisan event:restore-setup --if-empty
php artisan optimize

exec "$@"
