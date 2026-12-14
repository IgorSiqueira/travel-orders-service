<?php

namespace TravelOrders\Domain\TravelOrder;

use DateTimeImmutable;

/**
 * A Decisão de um Administrador sobre um Pedido de Viagem: quem decidiu e quando.
 */
final readonly class Decision
{
    public DateTimeImmutable $decidedAt;

    /**
     * O instante é guardado em UTC e em segundos inteiros, como é persistido e devolvido pela API.
     */
    public function __construct(
        public Administrator $decidedBy,
        DateTimeImmutable $decidedAt,
    ) {
        $this->decidedAt = new DateTimeImmutable('@'.$decidedAt->getTimestamp());
    }
}
