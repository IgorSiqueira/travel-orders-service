#!/bin/sh
# Monta o arquivo de definições que o RabbitMQ importa na subida: a topologia versionada
# (definitions.json) mais o usuário dos serviços, com a senha vinda do ambiente.
#
# Quando há definições para importar, o RabbitMQ não cria o usuário padrão; e o usuário não
# pode ficar no arquivo versionado sem levar a senha (ou o hash dela) para o repositório.
# Por isso ele é acrescentado aqui, com a senha guardada como hash SHA-256 com sal, no
# formato rabbit_password_hashing_sha256: base64(sal de 4 bytes + sha256(sal + senha)).
set -eu

: "${RABBITMQ_USER:?defina RABBITMQ_USER}"
: "${RABBITMQ_PASSWORD:?defina RABBITMQ_PASSWORD}"
case "$RABBITMQ_USER" in
    *[!A-Za-z0-9._-]*)
        echo "RABBITMQ_USER só aceita letras, números, ponto, hífen e sublinhado." >&2
        exit 1
        ;;
esac

work=$(mktemp -d)
head -c 4 /dev/urandom > "$work/salt"
{ cat "$work/salt"; printf '%s' "$RABBITMQ_PASSWORD"; } | openssl dgst -sha256 -binary > "$work/digest"
password_hash=$(cat "$work/salt" "$work/digest" | base64 -w 0)
rm -rf "$work"

# Abre o objeto com o usuário e a permissão dele e continua com a topologia versionada, sem o
# "{" que abre o objeto dela (a primeira chave do arquivo).
{
    printf '{\n'
    printf '  "users": [{"name": "%s", "password_hash": "%s", "hashing_algorithm": "rabbit_password_hashing_sha256", "tags": ["administrator"]}],\n' \
        "$RABBITMQ_USER" "$password_hash"
    printf '  "permissions": [{"user": "%s", "vhost": "/", "configure": ".*", "write": ".*", "read": ".*"}],\n' \
        "$RABBITMQ_USER"
    sed '0,/{/s/{//' /etc/rabbitmq/definitions.json
} > /tmp/definitions.json

exec docker-entrypoint.sh "$@"
