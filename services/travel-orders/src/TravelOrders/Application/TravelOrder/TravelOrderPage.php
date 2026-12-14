<?php

namespace TravelOrders\Application\TravelOrder;

/**
 * Uma página da listagem de Pedidos de Viagem.
 */
final readonly class TravelOrderPage
{
    /**
     * @param  list<TravelOrderView>  $travelOrders  os pedidos desta página
     * @param  int  $total  quantos pedidos atendem aos filtros, somando todas as páginas
     * @param  positive-int  $page
     * @param  positive-int  $perPage
     */
    public function __construct(
        public array $travelOrders,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
