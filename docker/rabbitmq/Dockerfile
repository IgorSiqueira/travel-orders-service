# syntax=docker/dockerfile:1

# RabbitMQ com o plugin rabbitmq-message-deduplication (ADR 0002). O plugin 0.8.0 é compilado
# para RabbitMQ 4.3 com Erlang 27, a combinação da imagem base (versão fixada para uma imagem
# nova da série 4.3 não trocar o Erlang sem aviso): não troque a versão do RabbitMQ sem
# conferir se o plugin a suporta.
FROM alpine:3.22 AS deduplication-plugin

ADD --checksum=sha256:ec8e1dd0a42aeff074983f66fff57ac045baed26c9466d9530e5a019a69e6684 \
    https://github.com/noxdafox/rabbitmq-message-deduplication/releases/download/0.8.0/plugins-rmqv4.3.x-erl27-elx1.18.zip \
    /tmp/plugins.zip
# O pacote traz o plugin e o runtime de Elixir de que ele precisa (elixir e logger).
RUN mkdir /plugins && unzip -q /tmp/plugins.zip -d /plugins

FROM rabbitmq:4.3.8-management

COPY --from=deduplication-plugin /plugins/*.ez /opt/rabbitmq/plugins/
RUN rabbitmq-plugins enable --offline rabbitmq_message_deduplication

COPY rabbitmq.conf /etc/rabbitmq/conf.d/20-travel-orders.conf
COPY definitions.json /etc/rabbitmq/definitions.json
COPY --chmod=755 entrypoint.sh /usr/local/bin/travel-orders-entrypoint.sh

# Sem isto, um `docker exec` ou o healthcheck (que rodam como root) podem criar o cookie do
# Erlang em /var/lib/rabbitmq antes do servidor, que depois não consegue lê-lo e não sobe.
USER rabbitmq

ENTRYPOINT ["travel-orders-entrypoint.sh"]
CMD ["rabbitmq-server"]
