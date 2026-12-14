<?php

namespace TravelOrders\Domain\TravelOrder;

use DateTimeImmutable;

/**
 * Agregado Pedido de Viagem: concentra as regras do pedido, sem depender do Laravel (ADR 0001 do serviço).
 */
final class TravelOrder
{
    private function __construct(
        private readonly TravelOrderId $id,
        private readonly Requester $requester,
        private readonly DestinationId $destination,
        private readonly DepartureTime $departure,
        private readonly ?ReturnTime $return,
        private readonly TravelOrderStatus $status,
    ) {}

    /**
     * Cria um Pedido de Viagem Solicitado.
     *
     * @param  DateTimeImmutable  $now  o horário atual, vindo de fora para as regras de data serem testáveis
     *
     * @throws DepartureMustBeInTheFuture
     * @throws ReturnMustBeAfterDeparture
     */
    public static function request(
        TravelOrderId $id,
        Requester $requester,
        DestinationId $destination,
        DepartureTime $departure,
        ?ReturnTime $return,
        DateTimeImmutable $now,
    ): self {
        if ($departure->value <= $now) {
            throw new DepartureMustBeInTheFuture;
        }

        if ($return !== null && $return->value <= $departure->value) {
            throw new ReturnMustBeAfterDeparture;
        }

        return new self($id, $requester, $destination, $departure, $return, TravelOrderStatus::Requested);
    }

    /**
     * Remonta um Pedido de Viagem já guardado, sem reaplicar as regras de criação (a Ida de um
     * pedido antigo pode já ter passado).
     */
    public static function reconstitute(
        TravelOrderId $id,
        Requester $requester,
        DestinationId $destination,
        DepartureTime $departure,
        ?ReturnTime $return,
        TravelOrderStatus $status,
    ): self {
        return new self($id, $requester, $destination, $departure, $return, $status);
    }

    public function id(): TravelOrderId
    {
        return $this->id;
    }

    public function requester(): Requester
    {
        return $this->requester;
    }

    public function destination(): DestinationId
    {
        return $this->destination;
    }

    public function departure(): DepartureTime
    {
        return $this->departure;
    }

    public function return(): ?ReturnTime
    {
        return $this->return;
    }

    public function status(): TravelOrderStatus
    {
        return $this->status;
    }
}
