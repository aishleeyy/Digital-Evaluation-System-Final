#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
for tool in php composer node npm; do
    command -v "$tool" >/dev/null 2>&1 || { echo "Install $tool before running setup."; exit 1; }
done
cd des-api
php -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);'
composer install --no-interaction --prefer-dist
if [ ! -f .env ]; then cp .env.example .env; fi
if [ ! -f database/database.sqlite ]; then touch database/database.sqlite; fi
php artisan config:clear
if ! grep -q '^APP_KEY=.' .env; then php artisan key:generate --force; fi
php artisan migrate --force
php artisan event:restore-setup --if-empty
cd ../des-web
npm ci --no-audit --no-fund
echo 'Setup complete. New admin login: des-api/storage/app/setup-credentials.txt.'
echo 'Start php artisan serve in des-api and npm start in des-web, in separate terminals.'
