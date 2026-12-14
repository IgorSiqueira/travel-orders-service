<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Status de um Pedido de Viagem.
 */
enum TravelOrderStatus: string
{
    /** Recém-criado, ainda sem Decisão. */
    case Requested = 'requested';

    /** Aprovado por um Administrador; status final. */
    case Approved = 'approved';

    /** Encerrado por um Administrador antes de ser aprovado; status final. */
    case Cancelled = 'cancelled';
}
