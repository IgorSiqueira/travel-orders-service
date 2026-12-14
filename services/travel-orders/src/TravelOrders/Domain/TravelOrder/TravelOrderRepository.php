<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Onde os Pedidos de Viagem são guardados e de onde são carregados para os comandos.
 *
 * As leituras da API não passam por aqui: usam uma consulta de leitura dedicada (ADR 0001 do serviço).
 */
interface TravelOrderRepository
{
    /**
     * Gera o identificador de um novo Pedido de Viagem.
     */
    public function nextIdentity(): TravelOrderId;

    public function save(TravelOrder $travelOrder): void;

    /**
     * Carrega o pedido para um comando, travando-o até o fim da transação em curso: dois comandos
     * sobre o mesmo pedido (edição e Decisão, por exemplo) rodam um depois do outro, desde que
     * cada um carregue e grave o pedido dentro de uma mesma transação.
     */
    public function find(TravelOrderId $id): ?TravelOrder;
}
