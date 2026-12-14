#!/bin/sh
# Prepara a API em produção antes de iniciar o php-fpm. O código e as dependências já estão na
# imagem; a configuração vem das variáveis de ambiente do container (não há .env).
set -eu

cd /var/www/html

# A cifra AES-256-CBC exige uma chave de 32 bytes: 32 caracteres usados como estão, ou base64:
# seguido de 32 bytes codificados (44 caracteres).
: "${APP_KEY:?defina APP_KEY}"
case "$APP_KEY" in
    base64:*) key_length=$(printf '%s' "${APP_KEY#base64:}" | wc -c) && expected=44 ;;
    *) key_length=$(printf '%s' "$APP_KEY" | wc -c) && expected=32 ;;
esac
if [ "$key_length" -ne "$expected" ]; then
    echo "APP_KEY precisa ter 32 caracteres, ou ser base64: seguido de 32 bytes em base64." >&2
    exit 1
fi

# Os caches dependem das variáveis de ambiente, por isso são gerados na subida, não no build.
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction

php artisan migrate --force --no-interaction
# Carrega o Catálogo de Destinos; o seed é idempotente e pode rodar a cada subida.
php artisan db:seed --class=DestinationCatalogSeeder --force --no-interaction

exec "$@"
