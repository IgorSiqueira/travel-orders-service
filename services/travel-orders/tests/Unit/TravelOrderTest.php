<?php

namespace Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TravelOrders\Domain\Person;
use TravelOrders\Domain\TravelOrder\DepartureMustBeInTheFuture;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\OnlyTheRequesterEdits;
use TravelOrders\Domain\TravelOrder\Requester;
use TravelOrders\Domain\TravelOrder\ReturnMustBeAfterDeparture;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

class TravelOrderTest extends TestCase
{
    private const NOW = '2027-03-10T12:00:00Z';

    public function test_new_travel_order_is_requested_by_the_person_who_creates_it(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-20T18:00:00Z');

        $this->assertSame(TravelOrderStatus::Requested, $order->status());
        $this->assertEquals(new Requester('sub-bruno', 'Bruno Costa', 'bruno.costa@example.com'), $order->requester());
        $this->assertSame(3550308, $order->destination()->code);
        $this->assertEquals(new DateTimeImmutable('2027-03-15T09:30:00Z'), $order->departure()->value);
        $this->assertEquals(new DateTimeImmutable('2027-03-20T18:00:00Z'), $order->return()?->value);
    }

    public function test_departure_and_return_informed_with_another_timezone_are_kept_in_utc(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00-03:00', return: '2027-03-20T08:00:00+02:00');

        $this->assertSame('2027-03-15 12:30:00 +00:00', $order->departure()->value->format('Y-m-d H:i:s P'));
        $this->assertSame('2027-03-20 06:00:00 +00:00', $order->return()?->value->format('Y-m-d H:i:s P'));
    }

    public function test_fractions_of_second_in_departure_and_return_are_discarded(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00.999Z', return: '2027-03-20T18:00:00.5Z');

        $this->assertEquals(new DateTimeImmutable('2027-03-15T09:30:00Z'), $order->departure()->value);
        $this->assertEquals(new DateTimeImmutable('2027-03-20T18:00:00Z'), $order->return()?->value);
    }

    public function test_one_way_travel_order_without_return_is_accepted(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->assertNull($order->return());
        $this->assertSame(TravelOrderStatus::Requested, $order->status());
    }

    public function test_departure_one_second_after_now_is_accepted(): void
    {
        $order = $this->request(departure: '2027-03-10T12:00:01Z');

        $this->assertEquals(new DateTimeImmutable('2027-03-10T12:00:01Z'), $order->departure()->value);
    }

    public function test_departure_at_the_current_time_is_rejected(): void
    {
        $this->expectException(DepartureMustBeInTheFuture::class);

        $this->request(departure: self::NOW);
    }

    public function test_departure_in_the_past_is_rejected(): void
    {
        $this->expectException(DepartureMustBeInTheFuture::class);

        $this->request(departure: '2027-03-09T12:00:00Z');
    }

    public function test_departure_is_compared_with_now_regardless_of_timezone(): void
    {
        $this->expectException(DepartureMustBeInTheFuture::class);

        // 11:00 em Brasília é 14:00 UTC, mas o "agora" é 15:00 UTC: a Ida já passou.
        $this->request(departure: '2027-03-10T11:00:00-03:00', now: '2027-03-10T15:00:00Z');
    }

    public function test_return_one_second_after_departure_is_accepted(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-15T09:30:01Z');

        $this->assertEquals(new DateTimeImmutable('2027-03-15T09:30:01Z'), $order->return()?->value);
    }

    public function test_return_at_the_same_time_as_departure_is_rejected(): void
    {
        $this->expectException(ReturnMustBeAfterDeparture::class);

        $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-15T09:30:00Z');
    }

    public function test_return_before_departure_is_rejected(): void
    {
        $this->expectException(ReturnMustBeAfterDeparture::class);

        $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-14T09:30:00Z');
    }

    public function test_return_is_compared_with_departure_regardless_of_timezone(): void
    {
        $this->expectException(ReturnMustBeAfterDeparture::class);

        // 08:00 em Brasília é 11:00 UTC, antes da Ida às 12:00 UTC do mesmo dia.
        $this->request(departure: '2027-03-15T12:00:00Z', return: '2027-03-15T08:00:00-03:00');
    }

    public function test_return_that_differs_from_departure_only_by_fractions_of_second_is_rejected(): void
    {
        $this->expectException(ReturnMustBeAfterDeparture::class);

        $this->request(departure: '2027-03-15T09:30:00.1Z', return: '2027-03-15T09:30:00.9Z');
    }

    public function test_requester_edits_destination_departure_and_return_of_requested_travel_order(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-20T18:00:00Z');

        $this->edit($order, destination: 3304557, departure: '2027-04-01T08:00:00-03:00', return: '2027-04-05T20:00:00-03:00');

        $this->assertSame(3304557, $order->destination()->code);
        $this->assertEquals(new DateTimeImmutable('2027-04-01T11:00:00Z'), $order->departure()->value);
        $this->assertEquals(new DateTimeImmutable('2027-04-05T23:00:00Z'), $order->return()?->value);
        $this->assertSame(TravelOrderStatus::Requested, $order->status());
        $this->assertEquals(new Requester('sub-bruno', 'Bruno Costa', 'bruno.costa@example.com'), $order->requester());
    }

    public function test_requester_includes_return_in_one_way_travel_order(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->edit($order, departure: '2027-03-15T09:30:00Z', return: '2027-03-20T18:00:00Z');

        $this->assertEquals(new DateTimeImmutable('2027-03-20T18:00:00Z'), $order->return()?->value);
    }

    public function test_requester_removes_return_turning_travel_order_into_one_way(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-20T18:00:00Z');

        $this->edit($order, departure: '2027-03-15T09:30:00Z', return: null);

        $this->assertNull($order->return());
    }

    public function test_edited_departure_in_the_past_is_rejected(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->expectException(DepartureMustBeInTheFuture::class);

        $this->edit($order, departure: '2027-03-09T12:00:00Z');
    }

    /**
     * @return iterable<string, array{TravelOrderStatus}>
     */
    public static function decidedStatuses(): iterable
    {
        yield 'Aprovado' => [TravelOrderStatus::Approved];
        yield 'Cancelado' => [TravelOrderStatus::Cancelled];
    }

    #[DataProvider('decidedStatuses')]
    public function test_travel_order_with_decision_is_not_edited(TravelOrderStatus $status): void
    {
        $order = $this->reconstitute(status: $status);

        try {
            $this->edit($order, destination: 3304557, departure: '2027-04-01T08:00:00Z');
            $this->fail('A edição de um pedido com Decisão deveria ser recusada.');
        } catch (TravelOrderIsNoLongerRequested) {
            $this->assertSame(3550308, $order->destination()->code);
            $this->assertEquals(new DateTimeImmutable('2027-03-15T09:30:00Z'), $order->departure()->value);
        }
    }

    public function test_edited_return_at_the_same_time_as_departure_is_rejected(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->expectException(ReturnMustBeAfterDeparture::class);

        $this->edit($order, departure: '2027-03-15T09:30:00Z', return: '2027-03-15T09:30:00Z');
    }

    public function test_edited_departure_after_the_return_is_rejected(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z', return: '2027-03-20T18:00:00Z');

        $this->expectException(ReturnMustBeAfterDeparture::class);

        $this->edit($order, departure: '2027-03-21T09:30:00Z', return: '2027-03-20T18:00:00Z');
    }

    public function test_departure_that_has_already_passed_must_be_replaced_by_a_future_one(): void
    {
        // Pedido criado antes, ainda Solicitado, cuja Ida já passou: mantê-la deixaria a edição com Ida no passado.
        $order = $this->reconstitute(departure: '2027-03-09T09:30:00Z');

        $this->expectException(DepartureMustBeInTheFuture::class);

        $this->edit($order, destination: 3304557, departure: '2027-03-09T09:30:00Z');
    }

    public function test_travel_order_whose_departure_has_passed_is_edited_with_a_new_future_departure(): void
    {
        $order = $this->reconstitute(departure: '2027-03-09T09:30:00Z');

        $this->edit($order, departure: '2027-03-12T09:30:00Z');

        $this->assertEquals(new DateTimeImmutable('2027-03-12T09:30:00Z'), $order->departure()->value);
    }

    public function test_another_requester_does_not_edit_the_travel_order(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->expectException(OnlyTheRequesterEdits::class);

        $this->edit($order, person: new Person('sub-carla', 'Carla Dias', 'carla.dias@example.com', isAdministrator: false));
    }

    public function test_administrator_does_not_edit_travel_order_of_another_requester(): void
    {
        $order = $this->request(departure: '2027-03-15T09:30:00Z');

        $this->expectException(OnlyTheRequesterEdits::class);

        $this->edit($order, person: new Person('sub-ana', 'Ana Souza', 'ana.souza@example.com', isAdministrator: true));
    }

    public function test_another_requester_does_not_edit_even_when_the_travel_order_has_a_decision(): void
    {
        $order = $this->reconstitute(status: TravelOrderStatus::Approved);

        $this->expectException(OnlyTheRequesterEdits::class);

        $this->edit($order, person: new Person('sub-carla', 'Carla Dias', 'carla.dias@example.com', isAdministrator: false));
    }

    public function test_administrator_edits_own_travel_order(): void
    {
        $administrator = new Person('sub-ana', 'Ana Souza', 'ana.souza@example.com', isAdministrator: true);
        $order = $this->reconstitute(requester: $administrator);

        $this->edit($order, destination: 3304557, person: $administrator);

        $this->assertSame(3304557, $order->destination()->code);
    }

    private function edit(
        TravelOrder $order,
        int $destination = 3550308,
        string $departure = '2027-03-15T09:30:00Z',
        ?string $return = null,
        ?Person $person = null,
        string $now = self::NOW,
    ): void {
        $order->edit(
            $person ?? self::requesterPerson(),
            new DestinationId($destination),
            DepartureTime::fromDateTime(new DateTimeImmutable($departure)),
            $return === null ? null : ReturnTime::fromDateTime(new DateTimeImmutable($return)),
            new DateTimeImmutable($now),
        );
    }

    /**
     * Um Pedido de Viagem já guardado, só de ida para São Paulo, no status informado.
     */
    private function reconstitute(
        TravelOrderStatus $status = TravelOrderStatus::Requested,
        string $departure = '2027-03-15T09:30:00Z',
        ?Person $requester = null,
    ): TravelOrder {
        return TravelOrder::reconstitute(
            TravelOrderId::fromString('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f'),
            Requester::fromPerson($requester ?? self::requesterPerson()),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable($departure)),
            null,
            $status,
        );
    }

    private static function requesterPerson(): Person
    {
        return new Person('sub-bruno', 'Bruno Costa', 'bruno.costa@example.com', isAdministrator: false);
    }

    private function request(string $departure, ?string $return = null, string $now = self::NOW): TravelOrder
    {
        return TravelOrder::request(
            TravelOrderId::fromString('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f'),
            Requester::fromPerson(self::requesterPerson()),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable($departure)),
            $return === null ? null : ReturnTime::fromDateTime(new DateTimeImmutable($return)),
            new DateTimeImmutable($now),
        );
    }
}
