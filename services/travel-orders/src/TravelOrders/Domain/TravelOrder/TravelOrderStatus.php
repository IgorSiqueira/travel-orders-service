<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Status de um Pedido de Viagem.
 */
enum TravelOrderStatus: string
{
    /** Recém-criado, ainda sem Decisão. */
    case Requested = 'requested';
}
