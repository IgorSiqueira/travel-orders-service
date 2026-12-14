<?php

namespace TravelOrders\Domain\TravelOrder;

use DomainException;

/**
 * O Pedido de Viagem já recebeu uma Decisão (Aprovado ou Cancelado) e não aceita mais mudanças:
 * só um pedido Solicitado pode ser editado ou receber uma Decisão.
 *
 * Não é uma TravelOrderRuleViolation: o problema não está nos dados enviados, e sim no status
 * atual do pedido (conflito de status, 409 na API).
 */
final class TravelOrderIsNoLongerRequested extends DomainException
{
    public function __construct()
    {
        parent::__construct('O Pedido de Viagem já recebeu uma Decisão e não está mais Solicitado.');
    }
}
