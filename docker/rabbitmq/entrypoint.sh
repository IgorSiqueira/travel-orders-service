#!/bin/sh
# Monta o arquivo de definições que o RabbitMQ importa na subida: a topologia versionada
# (definitions.json) mais os usuários, com as senhas vindas do ambiente.
#
# Quando há definições para importar, o RabbitMQ não cria o usuário padrão; e um usuário não
# pode ficar no arquivo versionado sem levar a senha (ou o hash dela) para o repositório.
# Por isso os usuários são acrescentados aqui, com a senha guardada como hash SHA-256 com sal,
# no formato rabbit_password_hashing_sha256: base64(sal de 4 bytes + sha256(sal + senha)).
#
# Usuários:
# - RABBITMQ_USER / RABBITMQ_PASSWORD (obrigatório): administrador, com acesso ao painel e a tudo
#   no vhost "/". Em desenvolvimento é também o usuário dos serviços.
# - RABBITMQ_PUBLISHER_USER / RABBITMQ_PUBLISHER_PASSWORD (opcional): só publica na exchange
#   travel-orders. Em produção é o usuário do relay do outbox.
# - RABBITMQ_CONSUMER_USER / RABBITMQ_CONSUMER_PASSWORD (opcional): só consome a fila das
#   Notificações. Em produção é o usuário do serviço de Notificações.
set -eu

: "${RABBITMQ_USER:?defina RABBITMQ_USER}"
: "${RABBITMQ_PASSWORD:?defina RABBITMQ_PASSWORD}"

users=''
permissions=''
names=' '

# Acrescenta um usuário: nome, senha, tags (JSON) e as expressões de configure, write e read.
add_user() {
    case "$1" in
        '' | *[!A-Za-z0-9._-]*)
            echo "Nome de usuário do RabbitMQ inválido ('$1'): use só letras, números, ponto, hífen e sublinhado." >&2
            exit 1
            ;;
    esac
    case "$names" in
        *" $1 "*)
            echo "O usuário '$1' do RabbitMQ aparece em mais de um papel: use um nome para cada." >&2
            exit 1
            ;;
    esac
    names="$names$1 "
    if [ -z "$2" ]; then
        echo "Defina a senha do usuário '$1' do RabbitMQ." >&2
        exit 1
    fi

    work=$(mktemp -d)
    head -c 4 /dev/urandom > "$work/salt"
    { cat "$work/salt"; printf '%s' "$2"; } | openssl dgst -sha256 -binary > "$work/digest"
    password_hash=$(cat "$work/salt" "$work/digest" | base64 -w 0)
    rm -rf "$work"

    users="$users${users:+, }{\"name\": \"$1\", \"password_hash\": \"$password_hash\", \"hashing_algorithm\": \"rabbit_password_hashing_sha256\", \"tags\": $3}"
    permissions="$permissions${permissions:+, }{\"user\": \"$1\", \"vhost\": \"/\", \"configure\": \"$4\", \"write\": \"$5\", \"read\": \"$6\"}"
}

add_user "$RABBITMQ_USER" "$RABBITMQ_PASSWORD" '["administrator"]' '.*' '.*' '.*'

# Publicar exige permissão de escrita só na exchange; as confirmações (publisher confirms) não
# exigem nada a mais. "^$" não casa com nenhum recurso.
if [ -n "${RABBITMQ_PUBLISHER_USER:-}" ]; then
    add_user "$RABBITMQ_PUBLISHER_USER" "${RABBITMQ_PUBLISHER_PASSWORD:-}" '[]' '^$' '^travel-orders$' '^$'
fi

# Consumir exige permissão de leitura só na fila; a rejeição para a fila de mensagens mortas é
# feita pelo próprio RabbitMQ, sem permissão do consumidor.
if [ -n "${RABBITMQ_CONSUMER_USER:-}" ]; then
    add_user "$RABBITMQ_CONSUMER_USER" "${RABBITMQ_CONSUMER_PASSWORD:-}" '[]' '^$' '^$' '^notifications\\.travel-order-decisions$'
fi

# Abre o objeto com os usuários e as permissões deles e continua com a topologia versionada, sem
# o "{" que abre o objeto dela (a primeira chave do arquivo).
{
    printf '{\n'
    printf '  "users": [%s],\n' "$users"
    printf '  "permissions": [%s],\n' "$permissions"
    sed '0,/{/s/{//' /etc/rabbitmq/definitions.json
} > /tmp/definitions.json

exec docker-entrypoint.sh "$@"
