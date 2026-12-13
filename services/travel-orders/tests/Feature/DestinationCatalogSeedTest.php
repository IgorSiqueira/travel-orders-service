<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use TravelOrders\Infrastructure\DestinationCatalog\DestinationModel;

class DestinationCatalogSeedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Total de municípios do IBGE, contando Brasília (DF), Fernando de Noronha (PE)
     * e Boa Esperança do Norte (MT), o mais recente.
     */
    private const IBGE_MUNICIPALITIES = 5571;

    public function test_seed_loads_every_ibge_municipality_into_the_destination_catalog(): void
    {
        $this->seed();

        $this->assertDatabaseCount(DestinationModel::class, self::IBGE_MUNICIPALITIES);
        $this->assertSame(27, DestinationModel::query()->distinct()->count('state'));
        $this->assertDatabaseHas(DestinationModel::class, ['id' => 5300108, 'name' => 'Brasília', 'state' => 'DF']);
        $this->assertDatabaseHas(DestinationModel::class, ['id' => 5101837, 'name' => 'Boa Esperança do Norte', 'state' => 'MT']);
        $this->assertDatabaseHas(DestinationModel::class, ['id' => 2510402, 'name' => "Olho d'Água", 'state' => 'PB']);
    }

    public function test_running_the_seed_again_does_not_duplicate_destinations(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount(DestinationModel::class, self::IBGE_MUNICIPALITIES);
    }
}
