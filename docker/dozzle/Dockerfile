# syntax=docker/dockerfile:1

# Dozzle (visor de logs, licença MIT) com login por usuário e senha vindos do ambiente.
#
# A autenticação simples do Dozzle lê os usuários de /data/users.yml, com a senha em bcrypt, e não
# aceita usuário e senha por variável de ambiente. A imagem oficial não tem shell, então o binário
# vai para uma imagem alpine, e o entrypoint gera o users.yml na subida com o próprio
# `dozzle generate`, a partir de DOZZLE_USERNAME e DOZZLE_PASSWORD.
FROM amir20/dozzle:v11.6.2 AS dozzle

FROM alpine:3.22

COPY --from=dozzle /dozzle /dozzle
COPY --chmod=755 entrypoint.sh /usr/local/bin/dozzle-entrypoint.sh
RUN mkdir /data

ENV DOZZLE_AUTH_PROVIDER=simple
EXPOSE 8080

ENTRYPOINT ["dozzle-entrypoint.sh"]
CMD []
