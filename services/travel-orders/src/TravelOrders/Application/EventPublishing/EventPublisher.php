<?php

namespace TravelOrders\Application\EventPublishing;

/**
 * Publica mensagens de evento no broker com confirmação de recebimento (publisher confirms).
 */
interface EventPublisher
{
    /**
     * Só retorna depois que o broker confirmou ter recebido a mensagem.
     *
     * @throws DuplicateEventRejected se o broker recusar a mensagem por já ter uma com a mesma chave de deduplicação
     * @throws EventPublishingFailed se o broker não confirmar a tempo, não tiver para onde levar a mensagem ou estiver fora do ar
     */
    public function publish(EventMessage $message): void;
}
