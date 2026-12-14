<?php

namespace Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TravelOrders\Domain\Person;
use TravelOrders\Domain\TravelOrder\Administrator;
use TravelOrders\Domain\TravelOrder\Decision;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\OnlyAnAdministratorDecides;
use TravelOrders\Domain\TravelOrder\Requester;
use TravelOrders\Domain\TravelOrder\RequesterCannotDecide;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderApproved;
use TravelOrders\Domain\TravelOrder\TravelOrderCancelled;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

class TravelOrderDecisionTest extends TestCase
{
    private const REQUESTED_AT = '2027-03-10T12:00:00Z';

    private const DECIDED_AT = '2027-03-11T08:15:00Z';

    public function test_administrator_approves_requested_travel_order(): void
    {
        $order = $this->requestedTravelOrder();

        $order->approve($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));

        $this->assertSame(TravelOrderStatus::Approved, $order->status());
        $this->assertEquals(Administrator::reconstitute('sub-ana', 'Ana Lima'), $order->decision()?->decidedBy);
        $this->assertEquals(new DateTimeImmutable(self::DECIDED_AT), $order->decision()?->decidedAt);
    }

    public function test_administrator_cancels_requested_travel_order(): void
    {
        $order = $this->requestedTravelOrder();

        $order->cancel($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));

        $this->assertSame(TravelOrderStatus::Cancelled, $order->status());
        $this->assertEquals(new Decision(Administrator::reconstitute('sub-ana', 'Ana Lima'), new DateTimeImmutable(self::DECIDED_AT)), $order->decision());
    }

    public function test_requested_travel_order_has_no_decision(): void
    {
        $this->assertNull($this->requestedTravelOrder()->decision());
    }

    public function test_decision_time_is_kept_in_utc_without_fractions_of_second(): void
    {
        $order = $this->requestedTravelOrder();

        $order->approve($this->administrator(), new DateTimeImmutable('2027-03-11T05:15:00.75-03:00'));

        $this->assertSame('2027-03-11 08:15:00.000000 +00:00', $order->decision()?->decidedAt->format('Y-m-d H:i:s.u P'));
    }

    public function test_person_without_administrator_role_cannot_decide(): void
    {
        $this->expectException(OnlyAnAdministratorDecides::class);

        Administrator::fromPerson(new Person('sub-carla', 'Carla Dias', 'carla.dias@example.com', isAdministrator: false));
    }

    public function test_administrator_cannot_approve_own_travel_order(): void
    {
        $order = $this->requestedTravelOrder(requester: $this->administratorPerson());

        try {
            $order->approve($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));
            $this->fail('O Administrador aprovou o próprio Pedido de Viagem.');
        } catch (RequesterCannotDecide) {
            $this->assertSame(TravelOrderStatus::Requested, $order->status());
            $this->assertNull($order->decision());
        }
    }

    public function test_administrator_cannot_cancel_own_travel_order(): void
    {
        $order = $this->requestedTravelOrder(requester: $this->administratorPerson());

        $this->expectException(RequesterCannotDecide::class);

        $order->cancel($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function decisionsOnAlreadyDecidedTravelOrders(): iterable
    {
        yield 'aprovar um pedido Aprovado' => ['approve', 'approve'];
        yield 'cancelar um pedido Aprovado' => ['approve', 'cancel'];
        yield 'aprovar um pedido Cancelado' => ['cancel', 'approve'];
        yield 'cancelar um pedido Cancelado' => ['cancel', 'cancel'];
    }

    #[DataProvider('decisionsOnAlreadyDecidedTravelOrders')]
    public function test_approved_and_cancelled_are_final(string $firstDecision, string $secondDecision): void
    {
        $order = $this->requestedTravelOrder();
        $order->{$firstDecision}($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));
        $decidedStatus = $order->status();
        $order->releaseEvents();

        try {
            $order->{$secondDecision}($this->anotherAdministrator(), new DateTimeImmutable('2027-03-12T10:00:00Z'));
            $this->fail('Um pedido já decidido recebeu outra Decisão.');
        } catch (TravelOrderIsNoLongerRequested) {
            $this->assertSame($decidedStatus, $order->status());
            $this->assertEquals(new Decision(Administrator::reconstitute('sub-ana', 'Ana Lima'), new DateTimeImmutable(self::DECIDED_AT)), $order->decision());
            $this->assertSame([], $order->releaseEvents());
        }
    }

    public function test_reconstituted_decided_travel_order_cannot_be_decided_again(): void
    {
        $order = TravelOrder::reconstitute(
            TravelOrderId::fromString('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f'),
            Requester::fromPerson($this->requesterPerson()),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable('2027-03-15T09:30:00Z')),
            null,
            TravelOrderStatus::Approved,
            new Decision(Administrator::reconstitute('sub-ana', 'Ana Lima'), new DateTimeImmutable(self::DECIDED_AT)),
        );

        $this->expectException(TravelOrderIsNoLongerRequested::class);

        $order->cancel($this->anotherAdministrator(), new DateTimeImmutable('2027-03-12T10:00:00Z'));
    }

    public function test_approval_records_travel_order_approved_event_with_order_requester_and_decision(): void
    {
        $order = $this->requestedTravelOrder();

        $order->approve($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));

        $this->assertEquals([new TravelOrderApproved(
            TravelOrderId::fromString('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f'),
            new Requester('sub-bruno', 'Bruno Costa', 'bruno.costa@example.com'),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable('2027-03-15T09:30:00Z')),
            ReturnTime::fromDateTime(new DateTimeImmutable('2027-03-20T18:00:00Z')),
            new Decision(Administrator::reconstitute('sub-ana', 'Ana Lima'), new DateTimeImmutable(self::DECIDED_AT)),
        )], $order->releaseEvents());
    }

    public function test_cancellation_records_travel_order_cancelled_event(): void
    {
        $order = $this->requestedTravelOrder();

        $order->cancel($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));

        $events = $order->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(TravelOrderCancelled::class, $events[0]);
        $this->assertSame(TravelOrderStatus::Cancelled, $events[0]->status());
        $this->assertSame('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f', $events[0]->travelOrderId->value);
    }

    public function test_released_events_are_not_released_again(): void
    {
        $order = $this->requestedTravelOrder();
        $order->approve($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));
        $order->releaseEvents();

        $this->assertSame([], $order->releaseEvents());
    }

    public function test_requesting_a_travel_order_records_no_decision_event(): void
    {
        $this->assertSame([], $this->requestedTravelOrder()->releaseEvents());
    }

    public function test_refused_decision_records_no_event(): void
    {
        $order = $this->requestedTravelOrder(requester: $this->administratorPerson());

        try {
            $order->approve($this->administrator(), new DateTimeImmutable(self::DECIDED_AT));
        } catch (RequesterCannotDecide) {
        }

        $this->assertSame([], $order->releaseEvents());
    }

    private function requestedTravelOrder(?Person $requester = null): TravelOrder
    {
        return TravelOrder::request(
            TravelOrderId::fromString('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f'),
            Requester::fromPerson($requester ?? $this->requesterPerson()),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable('2027-03-15T09:30:00Z')),
            ReturnTime::fromDateTime(new DateTimeImmutable('2027-03-20T18:00:00Z')),
            new DateTimeImmutable(self::REQUESTED_AT),
        );
    }

    private function requesterPerson(): Person
    {
        return new Person('sub-bruno', 'Bruno Costa', 'bruno.costa@example.com', isAdministrator: false);
    }

    private function administratorPerson(): Person
    {
        return new Person('sub-ana', 'Ana Lima', 'ana.lima@example.com', isAdministrator: true);
    }

    private function anotherAdministrator(): Administrator
    {
        return Administrator::fromPerson(new Person('sub-davi', 'Davi Rocha', 'davi.rocha@example.com', isAdministrator: true));
    }

    private function administrator(): Administrator
    {
        return Administrator::fromPerson($this->administratorPerson());
    }
}
