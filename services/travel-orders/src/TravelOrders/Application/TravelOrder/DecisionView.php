<?php

namespace TravelOrders\Application\TravelOrder;

use DateTimeImmutable;

/**
 * A Decisão de um Administrador sobre um Pedido de Viagem: quem decidiu e quando (em UTC).
 */
final readonly class DecisionView
{
    public function __construct(
        public string $decidedById,
        public string $decidedByName,
        public DateTimeImmutable $decidedAt,
    ) {}
}
