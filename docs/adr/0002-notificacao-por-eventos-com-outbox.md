# Notificação por eventos no RabbitMQ com transactional outbox

Quando um pedido é aprovado ou cancelado, o serviço de Pedidos de Viagem não envia a notificação: ele grava o evento (`TravelOrderApproved` ou `TravelOrderCancelled`) numa tabela de outbox na mesma transação da mudança de status, e um processo de retransmissão (relay) publica os eventos pendentes na exchange `travel-orders` do RabbitMQ. Um serviço de Notificações separado consome e envia a notificação (por enquanto simulada por log). Escolhemos eventos em vez de notificar diretamente para desacoplar os serviços, e o outbox em vez de publicar após o commit para não perder notificações quando o RabbitMQ estiver fora do ar.

## Consequências

- Garantir que cada evento chegue uma única vez é responsabilidade de Pedidos de Viagem e do RabbitMQ, não do consumidor: o relay só marca o evento como enviado após a confirmação de publicação do RabbitMQ (publisher confirm), trava os lotes com `FOR UPDATE SKIP LOCKED`, e publica com o `event_id` como chave de deduplicação. O plugin `rabbitmq-message-deduplication` descarta no RabbitMQ a repetição que sobra quando o relay cai entre a confirmação e a marcação. O consumidor em Go não deduplica.
- O plugin (0.8.0) suporta RabbitMQ 4.3, por isso usamos uma imagem própria fixada em 4.3. Não atualize o RabbitMQ sem confirmar que o plugin suporta a nova versão; sem o plugin, a repetição rara volta a chegar ao consumidor.
- O conteúdo do evento (payload) carrega tudo o que a notificação precisa (inclusive nome e e-mail do Solicitante), então Notificações nunca chama Pedidos de Viagem.

## Como ficou na implementação (issue #9)

O que a implementação do relay mostrou sobre a garantia de entrega única, sem mudar a decisão:

- A deduplicação é da fila das Notificações (`x-message-deduplication`), que precisa ser classic: o plugin não deduplica filas quorum. Ela só barra a repetição enquanto a primeira mensagem ainda está na fila; depois que as Notificações confirmam (`ack`) a primeira, uma repetição chega ao consumidor. A deduplicação na exchange, com cache por tempo, fecharia essa janela, mas mudaria a topologia combinada; fica como possível melhoria.
- No RabbitMQ 4.3, a fila recusa a repetição com um `nack` ao publicador e a manda para a `notifications.dlq` (com `x-death` de motivo `maxlen`). O relay lê esse `nack` como "o evento já está lá" e marca o evento como publicado, porque senão o tentaria de novo para sempre. As filas da topologia não têm limite de tamanho, e fora isso o RabbitMQ só manda `nack` num erro interno da fila; nesse caso raro o evento seria marcado sem ter chegado.
- O relay trava e marca um lote inteiro numa transação. Se ele cair no meio do lote, todos os eventos já confirmados daquele lote saem de novo, não só um; a deduplicação descarta os que ainda estão na fila.
- Um evento que o relay não consegue publicar segura os seguintes, para a ordem de gravação valer na fila. Isso inclui um tipo de evento sem routing key no relay, que hoje o outbox não grava: um tipo novo de evento precisa entrar no outbox e no relay juntos.
- A transação do relay usa `READ COMMITTED`: no `REPEATABLE READ` padrão, o `FOR UPDATE` travaria o intervalo onde entra o evento de cada Decisão nova, e a Decisão esperaria o relay (e o RabbitMQ).
