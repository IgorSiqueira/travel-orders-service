# syntax=docker/dockerfile:1

# Keycloak de produção (docker-compose.prod.yml). O desenvolvimento usa a imagem oficial em
# start-dev, com o realm montado do host; aqui o realm vai dentro da imagem, porque o Coolify não
# tem os arquivos do repositório no servidor para montar.
#
# As opções de build (banco e health check) ficam fixadas no `kc.sh build`, e o container sobe com
# `start --optimized`, sem refazer o build a cada subida.
FROM quay.io/keycloak/keycloak:26.8 AS build

ENV KC_DB=postgres
ENV KC_HEALTH_ENABLED=true
RUN /opt/keycloak/bin/kc.sh build

FROM quay.io/keycloak/keycloak:26.8

COPY --from=build /opt/keycloak/ /opt/keycloak/
# O realm é importado só se ainda não existir no banco (na primeira subida); senhas e duração do
# token vêm das variáveis de ambiente (placeholders no arquivo).
COPY travel-orders-realm.json /opt/keycloak/data/import/travel-orders-realm.json

ENTRYPOINT ["/opt/keycloak/bin/kc.sh"]
CMD ["start", "--optimized", "--import-realm"]
