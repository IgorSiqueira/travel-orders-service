<?php

namespace TravelOrders\Application\TravelOrder;

/**
 * Ordenação da listagem de Pedidos de Viagem.
 */
enum TravelOrderSort: string
{
    /** Do pedido criado mais recentemente para o mais antigo. */
    case CreatedAt = 'created_at';

    /** Pela Ida, das próximas viagens para as mais distantes. */
    case DepartureAt = 'departure_at';
}
