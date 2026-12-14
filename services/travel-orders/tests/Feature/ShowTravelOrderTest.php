<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

class ShowTravelOrderTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_REQUESTER = [
        'sub' => 'a1b2c3d4-0000-4000-8000-000000000002',
        'name' => 'Carla Dias',
        'email' => 'carla.dias@example.com',
    ];

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_requester_sees_own_travel_order_in_the_same_format_it_was_created(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->travelTo('2027-03-11 08:00:00');
        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders/'.$created['id']);

        $response->assertOk()->assertExactJson(['data' => $created]);
        $this->assertSame([
            'id' => $created['id'],
            'requester' => [
                'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
                'name' => 'Bruno Costa',
                'email' => 'bruno.costa@example.com',
            ],
            'destination' => ['id' => 3550308, 'name' => 'São Paulo', 'state' => 'SP'],
            'departure_at' => '2027-03-15T12:30:00Z',
            'return_at' => '2027-03-20T21:00:00Z',
            'status' => 'requested',
            'decision' => null,
            'created_at' => '2027-03-10T12:00:00Z',
            'updated_at' => '2027-03-10T12:00:00Z',
        ], $response->json('data'));
    }

    public function test_created_travel_order_location_points_to_its_query(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders', [
            'destination_id' => 3550308,
            'departure_at' => '2027-03-15T09:30:00-03:00',
        ]);

        $response->assertCreated()->assertHeader('Location', url('/api/v1/travel-orders/'.$response->json('data.id')));
    }

    public function test_requester_copy_keeps_name_and_email_from_the_moment_of_creation(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $tokenWithNewData = $this->keycloak->requesterToken(['name' => 'Bruno C. Costa', 'email' => 'bruno@example.com']);
        $response = $this->withToken($tokenWithNewData)->getJson('/api/v1/travel-orders/'.$created['id']);

        $response->assertOk()->assertJsonPath('data.requester', [
            'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
            'name' => 'Bruno Costa',
            'email' => 'bruno.costa@example.com',
        ]);
    }

    public function test_requester_gets_not_found_for_travel_order_of_another_requester(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->requesterToken(self::OTHER_REQUESTER))
            ->getJson('/api/v1/travel-orders/'.$created['id']);

        $this->assertNotFoundProblem($response);
    }

    public function test_administrator_sees_travel_order_of_any_requester(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders/'.$created['id']);

        $response->assertOk()->assertExactJson(['data' => $created]);
    }

    public function test_travel_order_that_does_not_exist_is_not_found(): void
    {
        $response = $this->withToken($this->keycloak->administratorToken())
            ->getJson('/api/v1/travel-orders/5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f');

        $this->assertNotFoundProblem($response);
    }

    public function test_identifier_that_is_not_a_uuid_is_not_found(): void
    {
        $response = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders/1');

        $this->assertNotFoundProblem($response);
    }

    public function test_identifier_in_uppercase_finds_the_travel_order(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->requesterToken())
            ->getJson('/api/v1/travel-orders/'.strtoupper($created['id']));

        $response->assertOk()->assertJsonPath('data.id', $created['id']);
    }

    public function test_querying_travel_order_requires_access_token(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->getJson('/api/v1/travel-orders/'.$created['id']);

        $this->assertUnauthorized($response);
    }

    /**
     * Cria um Pedido de Viagem como o Solicitante padrão e devolve o pedido da resposta.
     *
     * @return array<string, mixed>
     */
    private function createTravelOrderAsRequester(): array
    {
        /** @var array<string, mixed> $travelOrder */
        $travelOrder = $this->withToken($this->keycloak->requesterToken())
            ->postJson('/api/v1/travel-orders', [
                'destination_id' => 3550308,
                'departure_at' => '2027-03-15T09:30:00-03:00',
                'return_at' => '2027-03-20T18:00:00-03:00',
            ])
            ->assertCreated()
            ->json('data');

        $this->withoutToken();

        return $travelOrder;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertNotFoundProblem(TestResponse $response): void
    {
        $this->assertProblem($response, 404, 'Recurso não encontrado', 'O recurso solicitado não foi encontrado.');
    }
}
