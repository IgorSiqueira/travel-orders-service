<?php

namespace TravelOrders\Application\TravelOrder;

use RuntimeException;
use Throwable;

/**
 * O Pedido de Viagem do comando não existe ou não está ao alcance da Pessoa que o executou: as
 * duas situações respondem igual, para não revelar que o pedido de outro Solicitante existe.
 */
final class TravelOrderNotFound extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Pedido de Viagem não encontrado.', previous: $previous);
    }
}
