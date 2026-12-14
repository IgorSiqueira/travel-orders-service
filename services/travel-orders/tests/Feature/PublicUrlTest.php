<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesTravelOrders;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

/**
 * Em produção a API recebe HTTP do proxy, com o HTTPS terminado no túnel da Cloudflare (ADR 0005):
 * os links que ela devolve precisam sair com a URL pública (APP_URL), não com a da requisição.
 */
class PublicUrlTest extends TestCase
{
    use CreatesTravelOrders;
    use RefreshDatabase;

    private const PUBLIC_URL = 'https://travel-api.example.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);
        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_in_production_created_travel_order_location_uses_the_public_url(): void
    {
        $this->bootAsProduction();

        $response = $this->withToken($this->keycloak->requesterToken())->postJson('http://internal/api/v1/travel-orders', [
            'destination_id' => self::SAO_PAULO,
            'departure_at' => '2027-03-15T09:30:00-03:00',
        ]);

        $response->assertCreated()
            ->assertHeader('Location', self::PUBLIC_URL.'/api/v1/travel-orders/'.$response->json('data.id'));
    }

    public function test_in_production_pagination_links_use_the_public_url(): void
    {
        $this->createTravelOrderAsRequester();
        $this->createTravelOrderAsRequester();
        $this->bootAsProduction();

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('http://internal/api/v1/travel-orders?per_page=1');

        $response->assertOk()
            ->assertJsonPath('links.first', self::PUBLIC_URL.'/api/v1/travel-orders?per_page=1&page=1')
            ->assertJsonPath('links.next', self::PUBLIC_URL.'/api/v1/travel-orders?per_page=1&page=2');
    }

    private function bootAsProduction(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => self::PUBLIC_URL.'/']);

        (new AppServiceProvider($this->app))->boot();
    }
}
