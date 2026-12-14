<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Evento de domínio: um Administrador cancelou um Pedido de Viagem Solicitado.
 */
final readonly class TravelOrderCancelled extends TravelOrderDecided
{
    public function status(): TravelOrderStatus
    {
        return TravelOrderStatus::Cancelled;
    }
}
