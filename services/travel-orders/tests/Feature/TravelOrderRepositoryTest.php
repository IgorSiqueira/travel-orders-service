<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use TravelOrders\Domain\TravelOrder\Administrator;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\Requester;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;

/**
 * O repositório guarda e carrega o agregado sem perder nada no mapeamento com o model,
 * para os comandos que carregam o Pedido de Viagem (edição e Decisão).
 */
class TravelOrderRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private TravelOrderRepository $travelOrders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);
        $this->travelOrders = $this->app->make(TravelOrderRepository::class);
    }

    public function test_saved_travel_order_is_loaded_back_as_it_was(): void
    {
        $travelOrder = $this->requestTravelOrder(return: '2027-03-20T21:00:00Z');

        $this->travelOrders->save($travelOrder);

        $this->assertEquals($travelOrder, $this->travelOrders->find($travelOrder->id()));
    }

    public function test_saved_one_way_travel_order_is_loaded_back_without_return(): void
    {
        $travelOrder = $this->requestTravelOrder(return: null);

        $this->travelOrders->save($travelOrder);

        $this->assertNull($this->travelOrders->find($travelOrder->id())?->return());
    }

    public function test_decided_travel_order_is_loaded_back_with_its_decision(): void
    {
        $travelOrder = $this->requestTravelOrder(return: null);
        $this->travelOrders->save($travelOrder);
        $travelOrder->approve(Administrator::reconstitute('a1b2c3d4-0000-4000-8000-0000000000ad', 'Ana Lima'), new DateTimeImmutable('2027-03-11T08:15:00Z'));
        $travelOrder->releaseEvents();

        $this->travelOrders->save($travelOrder);

        $this->assertEquals($travelOrder, $this->travelOrders->find($travelOrder->id()));
    }

    public function test_travel_order_that_was_never_saved_is_not_found(): void
    {
        $this->assertNull($this->travelOrders->find($this->travelOrders->nextIdentity()));
    }

    public function test_each_new_identity_is_different(): void
    {
        $this->assertNotEquals($this->travelOrders->nextIdentity(), $this->travelOrders->nextIdentity());
    }

    private function requestTravelOrder(?string $return): TravelOrder
    {
        return TravelOrder::request(
            $this->travelOrders->nextIdentity(),
            new Requester('a1b2c3d4-0000-4000-8000-000000000001', 'Bruno Costa', 'bruno.costa@example.com'),
            new DestinationId(3550308),
            DepartureTime::fromDateTime(new DateTimeImmutable('2027-03-15T12:30:00Z')),
            $return === null ? null : ReturnTime::fromDateTime(new DateTimeImmutable($return)),
            new DateTimeImmutable('2027-03-10T12:00:00Z'),
        );
    }
}
