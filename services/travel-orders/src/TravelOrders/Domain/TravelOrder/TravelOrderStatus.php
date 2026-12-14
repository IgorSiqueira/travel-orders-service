<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Status de um Pedido de Viagem.
 */
enum TravelOrderStatus: string
{
    /** Recém-criado, ainda sem Decisão. */
    case Requested = 'requested';

    /** Final: um Administrador autorizou a viagem. */
    case Approved = 'approved';

    /** Final: um Administrador encerrou o pedido antes de aprová-lo. */
    case Cancelled = 'cancelled';
}
