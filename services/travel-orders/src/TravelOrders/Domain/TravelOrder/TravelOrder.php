<?php

namespace TravelOrders\Domain\TravelOrder;

use DateTimeImmutable;
use LogicException;
use TravelOrders\Domain\Person;

/**
 * Agregado Pedido de Viagem: concentra as regras do pedido, sem depender do Laravel (ADR 0001 do serviço).
 */
final class TravelOrder
{
    /**
     * Eventos de domínio gerados desde que o pedido foi carregado ou criado, ainda não entregues.
     *
     * @var list<TravelOrderDecided>
     */
    private array $events = [];

    private function __construct(
        private readonly TravelOrderId $id,
        private readonly Requester $requester,
        private DestinationId $destination,
        private DepartureTime $departure,
        private ?ReturnTime $return,
        private TravelOrderStatus $status,
        private ?Decision $decision = null,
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
        self::guardDepartureAndReturn($departure, $return, $now);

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
        ?Decision $decision = null,
    ): self {
        return new self($id, $requester, $destination, $departure, $return, $status, $decision);
    }

    /**
     * Altera Destino, Ida e Volta do pedido Solicitado; a Volta nula transforma o pedido em só de ida.
     *
     * @param  Person  $person  quem pede a edição: só o próprio Solicitante edita, nem o Administrador edita pedido alheio
     * @param  DateTimeImmutable  $now  o horário atual, vindo de fora para as regras de data serem testáveis
     *
     * @throws OnlyTheRequesterEdits
     * @throws TravelOrderIsNoLongerRequested
     * @throws DepartureMustBeInTheFuture
     * @throws ReturnMustBeAfterDeparture
     */
    public function edit(
        Person $person,
        DestinationId $destination,
        DepartureTime $departure,
        ?ReturnTime $return,
        DateTimeImmutable $now,
    ): void {
        if ($person->id !== $this->requester->id) {
            throw new OnlyTheRequesterEdits;
        }

        if ($this->status !== TravelOrderStatus::Requested) {
            throw new TravelOrderIsNoLongerRequested;
        }

        self::guardDepartureAndReturn($departure, $return, $now);

        $this->destination = $destination;
        $this->departure = $departure;
        $this->return = $return;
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

    public function decision(): ?Decision
    {
        return $this->decision;
    }

    /**
     * Decisão de aprovar o pedido, registrando quem decidiu e quando.
     *
     * @throws RequesterCannotDecide
     * @throws TravelOrderIsNoLongerRequested
     */
    public function approve(Administrator $administrator, DateTimeImmutable $now): void
    {
        $this->decide(TravelOrderStatus::Approved, $administrator, $now);
        $this->events[] = new TravelOrderApproved(...$this->decisionEventData());
    }

    /**
     * Decisão de cancelar o pedido, registrando quem decidiu e quando.
     *
     * @throws RequesterCannotDecide
     * @throws TravelOrderIsNoLongerRequested
     */
    public function cancel(Administrator $administrator, DateTimeImmutable $now): void
    {
        $this->decide(TravelOrderStatus::Cancelled, $administrator, $now);
        $this->events[] = new TravelOrderCancelled(...$this->decisionEventData());
    }

    private function decide(TravelOrderStatus $status, Administrator $administrator, DateTimeImmutable $now): void
    {
        if ($administrator->id === $this->requester->id) {
            throw new RequesterCannotDecide;
        }

        if ($this->status !== TravelOrderStatus::Requested) {
            throw new TravelOrderIsNoLongerRequested;
        }

        $this->status = $status;
        $this->decision = new Decision($administrator, $now);
    }

    /**
     * O que o evento de Decisão carrega: o pedido, o Solicitante e a Decisão recém-tomada.
     *
     * @return array{travelOrderId: TravelOrderId, requester: Requester, destination: DestinationId, departure: DepartureTime, return: ?ReturnTime, decision: Decision}
     */
    private function decisionEventData(): array
    {
        return [
            'travelOrderId' => $this->id,
            'requester' => $this->requester,
            'destination' => $this->destination,
            'departure' => $this->departure,
            'return' => $this->return,
            'decision' => $this->decision ?? throw new LogicException('Evento de Decisão sem Decisão.'),
        ];
    }

    /**
     * Entrega os eventos de domínio gerados até aqui, uma única vez, para serem gravados no outbox.
     *
     * @return list<TravelOrderDecided>
     */
    public function releaseEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    /**
     * Ida no futuro e Volta, quando houver, depois da Ida: vale na criação e na edição.
     *
     * @throws DepartureMustBeInTheFuture
     * @throws ReturnMustBeAfterDeparture
     */
    private static function guardDepartureAndReturn(DepartureTime $departure, ?ReturnTime $return, DateTimeImmutable $now): void
    {
        if ($departure->value <= $now) {
            throw new DepartureMustBeInTheFuture;
        }

        if ($return !== null && $return->value <= $departure->value) {
            throw new ReturnMustBeAfterDeparture;
        }
    }
}
