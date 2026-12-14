<?php

namespace TravelOrders\Application;

use TravelOrders\Domain\TravelOrder\TravelOrderDecided;

/**
 * Transactional outbox (ADR 0002): os eventos de domínio gravados aqui, na mesma transação da
 * mudança que os gerou, são publicados depois no RabbitMQ por um processo à parte (relay).
 */
interface Outbox
{
    public function record(TravelOrderDecided $event): void;
}
