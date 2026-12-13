#!/bin/sh
# Prepara o ambiente de desenvolvimento antes de iniciar o processo principal.
set -e

cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --no-interaction
fi

php artisan migrate --force --no-interaction
# Carrega o Catálogo de Destinos; o seed é idempotente e pode rodar a cada subida.
php artisan db:seed --class=DestinationCatalogSeeder --force --no-interaction

exec "$@"
