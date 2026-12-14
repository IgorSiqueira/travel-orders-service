<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Evento de domínio: um Pedido de Viagem recebeu uma Decisão.
 *
 * Carrega tudo o que a Notificação precisa (pedido, Solicitante e Decisão), porque o serviço de
 * Notificações nunca consulta Pedidos de Viagem (ADR 0002).
 */
abstract readonly class TravelOrderDecided
{
    public function __construct(
        public TravelOrderId $travelOrderId,
        public Requester $requester,
        public DestinationId $destination,
        public DepartureTime $departure,
        public ?ReturnTime $return,
        public Decision $decision,
    ) {}

    /**
     * O status em que a Decisão deixou o pedido.
     */
    abstract public function status(): TravelOrderStatus;
}
