<?php

namespace TravelOrders\Application\TravelOrder;

use TravelOrders\Domain\Person;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Consulta de leitura dos Pedidos de Viagem, já no formato da API e sem passar pelo agregado.
 *
 * Aplica a visibilidade: o Solicitante só enxerga os próprios pedidos; o Administrador enxerga todos.
 */
interface TravelOrderQuery
{
    /**
     * O pedido com o identificador, se existir e estiver visível para a Pessoa.
     */
    public function findVisibleTo(TravelOrderId $id, Person $viewer): ?TravelOrderView;

    /**
     * Uma página dos pedidos visíveis para a Pessoa que atendem aos filtros, na ordenação pedida.
     *
     * @param  positive-int  $page
     * @param  positive-int  $perPage
     */
    public function listVisibleTo(Person $viewer, TravelOrderFilters $filters, TravelOrderSort $sort, int $page, int $perPage): TravelOrderPage;
}
