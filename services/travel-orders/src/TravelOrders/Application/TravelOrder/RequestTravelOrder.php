<?php

namespace TravelOrders\Application\TravelOrder;

use DateTimeImmutable;
use TravelOrders\Application\Clock;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\Requester;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;
use TravelOrders\Domain\TravelOrder\TravelOrderRuleViolation;

/**
 * Caso de uso: a Pessoa autenticada cria um Pedido de Viagem, do qual passa a ser o Solicitante.
 */
final readonly class RequestTravelOrder
{
    public function __construct(
        private CurrentPerson $currentPerson,
        private TravelOrderRepository $travelOrders,
        private Clock $clock,
    ) {}

    /**
     * @param  int  $destinationId  código IBGE de um Destino do Catálogo de Destinos
     *
     * @throws TravelOrderRuleViolation
     */
    public function handle(int $destinationId, DateTimeImmutable $departure, ?DateTimeImmutable $return): TravelOrderId
    {
        $travelOrder = TravelOrder::request(
            $this->travelOrders->nextIdentity(),
            Requester::fromPerson($this->currentPerson->get()),
            new DestinationId($destinationId),
            DepartureTime::fromDateTime($departure),
            $return === null ? null : ReturnTime::fromDateTime($return),
            $this->clock->now(),
        );

        $this->travelOrders->save($travelOrder);

        return $travelOrder->id();
    }
}
