<?php

namespace TravelOrders\Domain\TravelOrder;

use DomainException;

/**
 * Só o próprio Solicitante edita um Pedido de Viagem; o Administrador não edita pedidos alheios.
 */
final class OnlyTheRequesterEdits extends DomainException
{
    public function __construct()
    {
        parent::__construct('Só o Solicitante do Pedido de Viagem pode editá-lo.');
    }
}
