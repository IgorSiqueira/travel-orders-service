<?php

namespace TravelOrders\Application\TravelOrder;

use RuntimeException;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Um comando foi pedido sobre um Pedido de Viagem que não existe.
 */
final class TravelOrderNotFound extends RuntimeException
{
    public function __construct(TravelOrderId $id)
    {
        parent::__construct(sprintf('O Pedido de Viagem %s não existe.', $id->value));
    }
}
