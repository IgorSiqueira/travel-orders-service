<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Referência ao Destino de um Pedido de Viagem: uma cidade do Catálogo de Destinos, pelo código IBGE.
 */
final readonly class DestinationId
{
    public function __construct(public int $code) {}
}
