# Notificação por eventos no RabbitMQ com transactional outbox

Quando um pedido é aprovado ou cancelado, o serviço de Pedidos de Viagem não envia a notificação: ele grava o evento (`TravelOrderApproved` ou `TravelOrderCancelled`) numa tabela de outbox na mesma transação da mudança de status, e um processo de retransmissão (relay) publica os eventos pendentes na exchange `travel-orders` do RabbitMQ. Um serviço de Notificações separado consome e envia a notificação (por enquanto simulada por log). Escolhemos eventos em vez de notificar diretamente para desacoplar os serviços, e o outbox em vez de publicar após o commit para não perder notificações quando o RabbitMQ estiver fora do ar.

## Consequências

- Garantir que cada evento chegue uma única vez é responsabilidade de Pedidos de Viagem e do RabbitMQ, não do consumidor: o relay só marca o evento como enviado após a confirmação de publicação do RabbitMQ (publisher confirm), trava os lotes com `FOR UPDATE SKIP LOCKED`, e publica com o `event_id` como chave de deduplicação. O plugin `rabbitmq-message-deduplication` descarta no RabbitMQ a repetição que sobra quando o relay cai entre a confirmação e a marcação. O consumidor em Go não deduplica.
- O plugin (0.8.0) suporta RabbitMQ 4.3, por isso usamos uma imagem própria fixada em 4.3. Não atualize o RabbitMQ sem confirmar que o plugin suporta a nova versão; sem o plugin, a repetição rara volta a chegar ao consumidor.
- O conteúdo do evento (payload) carrega tudo o que a notificação precisa (inclusive nome e e-mail do Solicitante), então Notificações nunca chama Pedidos de Viagem.
