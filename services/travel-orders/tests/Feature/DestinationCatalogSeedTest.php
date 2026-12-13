<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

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

        $this->assertSame(self::IBGE_MUNICIPALITIES, DB::table('destinations')->count());
        $this->assertSame(27, DB::table('destinations')->distinct()->count('state'));
        $this->assertDatabaseHas('destinations', ['id' => 5300108, 'name' => 'Brasília', 'state' => 'DF']);
        $this->assertDatabaseHas('destinations', ['id' => 5101837, 'name' => 'Boa Esperança do Norte', 'state' => 'MT']);
        $this->assertDatabaseHas('destinations', ['id' => 2510402, 'name' => "Olho d'Água", 'state' => 'PB']);
    }

    public function test_running_the_seed_again_does_not_duplicate_destinations(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(self::IBGE_MUNICIPALITIES, DB::table('destinations')->count());
    }
}
