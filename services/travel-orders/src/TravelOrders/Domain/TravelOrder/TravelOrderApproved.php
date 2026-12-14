<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Evento de domínio: um Administrador aprovou um Pedido de Viagem Solicitado.
 */
final readonly class TravelOrderApproved extends TravelOrderDecided
{
    public function status(): TravelOrderStatus
    {
        return TravelOrderStatus::Approved;
    }
}
