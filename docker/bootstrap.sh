#!/usr/bin/env bash
# Prepara o projeto (raiz = Laravel) dentro do container. Uso: make setup
# Nunca usa migrate:fresh. Preserva o .env existente.
set -euo pipefail
cd /var/www/app
[ -f artisan ] || { echo "Coloque o esqueleto do Laravel 13 na raiz do projeto antes (composer create-project laravel/laravel)."; exit 1; }
[ -f .env ] || cp .env.example .env
sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/; s/^# *DB_HOST=.*/DB_HOST=db/; s/^# *DB_PORT=.*/DB_PORT=3306/; s/^# *DB_DATABASE=.*/DB_DATABASE=loja/; s/^# *DB_USERNAME=.*/DB_USERNAME=loja/; s/^# *DB_PASSWORD=.*/DB_PASSWORD=secret/' .env
composer install --no-interaction
composer require laravel/sanctum --no-interaction
composer require pestphp/pest pestphp/pest-plugin-laravel --dev --with-all-dependencies --no-interaction
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --class=CategorySeeder --force
php artisan storage:link || true
echo "Pronto. Rode: docker compose up"
