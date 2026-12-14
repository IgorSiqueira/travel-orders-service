#!/bin/sh
# Pede ao Keycloak um token de acesso por usuário e senha (direct access grant) e imprime só o token.
# Roda dentro do container da API, que alcança o Keycloak pela rede interna do compose; o `iss`
# do token sai com a URL pública mesmo assim, porque o Keycloak tem o hostname fixado.
# Uso: keycloak-token.sh <usuário> <senha>
set -eu

response=$(curl -sS -X POST "${KEYCLOAK_INTERNAL_URL}/realms/${KEYCLOAK_REALM:-travel-orders}/protocol/openid-connect/token" \
    --data-urlencode grant_type=password \
    --data-urlencode client_id="${KEYCLOAK_CLIENT_ID:-travel-orders-api}" \
    --data-urlencode username="$1" \
    --data-urlencode password="$2")

printf '%s' "$response" | php -r '
    $body = json_decode(stream_get_contents(STDIN), true);
    if (! isset($body["access_token"])) {
        fwrite(STDERR, "Não foi possível obter o token: ".json_encode($body, JSON_UNESCAPED_UNICODE).PHP_EOL);
        exit(1);
    }
    echo $body["access_token"], PHP_EOL;
'
