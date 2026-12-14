<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * O Administrador tentou aprovar ou cancelar um Pedido de Viagem do qual é o Solicitante.
 */
final class RequesterCannotDecide extends DecisionNotAllowed
{
    public function __construct()
    {
        parent::__construct('Ninguém pode aprovar ou cancelar um Pedido de Viagem do qual é o Solicitante.');
    }
}
