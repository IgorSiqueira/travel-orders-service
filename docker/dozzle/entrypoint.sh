#!/bin/sh
# Gera /data/users.yml com o único usuário do Dozzle e inicia o Dozzle.
# A senha vai pela entrada padrão do `dozzle generate`, para não aparecer na lista de processos.
set -eu

: "${DOZZLE_USERNAME:?defina DOZZLE_USERNAME}"
: "${DOZZLE_PASSWORD:?defina DOZZLE_PASSWORD}"

printf '%s' "$DOZZLE_PASSWORD" \
    | /dozzle generate "$DOZZLE_USERNAME" --name "$DOZZLE_USERNAME" > /data/users.yml

exec /dozzle "$@"
