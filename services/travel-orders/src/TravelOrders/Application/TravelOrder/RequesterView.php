<?php

namespace TravelOrders\Application\TravelOrder;

/**
 * O Solicitante de um Pedido de Viagem, como foi copiado no momento da criação.
 */
final readonly class RequesterView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
    ) {}
}
