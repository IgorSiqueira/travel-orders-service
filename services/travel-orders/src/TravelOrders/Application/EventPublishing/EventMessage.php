<?php

namespace TravelOrders\Application\EventPublishing;

/**
 * Um evento do outbox no formato de mensagem a publicar no broker (ADR 0002).
 *
 * O messageId e a deduplicationKey são o event_id do evento: o broker descarta uma segunda
 * mensagem com a mesma chave, o que torna seguro publicar de novo um evento cuja marcação
 * como publicado se perdeu.
 */
final readonly class EventMessage
{
    public function __construct(
        public string $messageId,
        public string $deduplicationKey,
        public string $type,
        public string $routingKey,
        public string $body,
    ) {}
}
