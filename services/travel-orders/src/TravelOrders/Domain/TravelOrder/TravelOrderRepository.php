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

    public function find(TravelOrderId $id): ?TravelOrder;
}
