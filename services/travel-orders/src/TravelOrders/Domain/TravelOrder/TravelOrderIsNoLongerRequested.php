<?php

namespace TravelOrders\Domain\TravelOrder;

use DomainException;

/**
 * O Pedido de Viagem já recebeu uma Decisão: Aprovado e Cancelado são finais, então ele não pode
 * mais ser editado nem receber outra Decisão.
 *
 * Não é uma TravelOrderRuleViolation porque não se refere a um campo enviado: é conflito com o
 * status atual do pedido.
 */
final class TravelOrderIsNoLongerRequested extends DomainException
{
    public function __construct(public readonly TravelOrderStatus $status)
    {
        parent::__construct(sprintf('O Pedido de Viagem não está mais Solicitado (status atual: %s).', $status->value));
    }
}
