<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;

class EditTravelOrderTest extends TestCase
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

    public function test_requester_edits_destination_departure_and_return_of_requested_travel_order(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->travelTo('2027-03-11 08:00:00');
        $response = $this->editAsRequester($created['id'], [
            'destination_id' => 3304557,
            'departure_at' => '2027-04-01T08:00:00-03:00',
            'return_at' => '2027-04-05T20:00:00-03:00',
        ]);

        $response->assertOk()->assertExactJson(['data' => [
            ...$created,
            'destination' => ['id' => 3304557, 'name' => 'Rio de Janeiro', 'state' => 'RJ'],
            'departure_at' => '2027-04-01T11:00:00Z',
            'return_at' => '2027-04-05T23:00:00Z',
            'updated_at' => '2027-03-11T08:00:00Z',
        ]]);
        $this->showAsRequester($created['id'])
            ->assertOk()
            ->assertExactJson(['data' => $response->json('data')]);
    }

    public function test_requester_includes_return_in_one_way_travel_order(): void
    {
        $created = $this->createTravelOrderAsRequester(['return_at' => null]);

        $response = $this->editAsRequester($created['id'], ['return_at' => '2027-03-20T18:00:00-03:00']);

        $response->assertOk()
            ->assertJsonPath('data.departure_at', '2027-03-15T12:30:00Z')
            ->assertJsonPath('data.return_at', '2027-03-20T21:00:00Z');
    }

    public function test_return_sent_as_null_removes_the_return(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['return_at' => null]);

        $response->assertOk()
            ->assertJsonPath('data.departure_at', '2027-03-15T12:30:00Z')
            ->assertJsonPath('data.return_at', null);
        $this->assertNull($this->showAsRequester($created['id'])->json('data.return_at'));
    }

    public function test_fields_not_sent_are_kept(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['destination_id' => 3304557]);

        $response->assertOk()
            ->assertJsonPath('data.destination.id', 3304557)
            ->assertJsonPath('data.departure_at', $created['departure_at'])
            ->assertJsonPath('data.return_at', $created['return_at']);
    }

    public function test_status_and_requester_sent_in_the_request_body_are_ignored(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], [
            'status' => 'approved',
            'requester' => ['id' => 'outra-pessoa', 'name' => 'Outra Pessoa', 'email' => 'outra@example.com'],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.requester', $created['requester']);
    }

    public function test_destination_outside_the_catalog_is_rejected(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['destination_id' => 9999999]);

        $this->assertValidationProblem($response, ['destination_id' => 'O Destino informado não está no Catálogo de Destinos.']);
    }

    public function test_destination_and_departure_cannot_be_removed(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['destination_id' => null, 'departure_at' => null]);

        $this->assertValidationProblem($response, [
            'destination_id' => 'O campo Destino é obrigatório.',
            'departure_at' => 'O campo Ida é obrigatório.',
        ]);
    }

    public function test_departure_in_the_past_is_rejected(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['departure_at' => '2027-03-10T09:00:00-03:00', 'return_at' => null]);

        $this->assertValidationProblem($response, ['departure_at' => 'A Ida deve ser no futuro.']);
    }

    public function test_departure_that_has_already_passed_is_rejected_even_when_not_sent(): void
    {
        $created = $this->createTravelOrderAsRequester(['return_at' => null]);

        $this->travelTo('2027-03-16 12:00:00');
        $response = $this->editAsRequester($created['id'], ['destination_id' => 3304557]);

        $this->assertValidationProblem($response, ['departure_at' => 'A Ida deve ser no futuro.']);
    }

    public function test_return_before_departure_is_rejected(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], [
            'departure_at' => '2027-03-15T09:30:00-03:00',
            'return_at' => '2027-03-14T09:30:00-03:00',
        ]);

        $this->assertValidationProblem($response, ['return_at' => 'A Volta deve ser posterior à Ida.']);
    }

    public function test_departure_moved_after_the_current_return_is_rejected(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], ['departure_at' => '2027-03-21T09:30:00-03:00']);

        $this->assertValidationProblem($response, ['return_at' => 'A Volta deve ser posterior à Ida.']);
    }

    public function test_departure_and_return_without_timezone_are_rejected(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->editAsRequester($created['id'], [
            'departure_at' => '2027-03-16T09:30:00',
            'return_at' => '2027-03-21',
        ]);

        $this->assertValidationProblem($response, [
            'departure_at' => 'O campo Ida deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
            'return_at' => 'O campo Volta deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
        ]);
    }

    public function test_rejected_edit_keeps_the_travel_order_unchanged(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->editAsRequester($created['id'], [
            'destination_id' => 3304557,
            'departure_at' => '2027-03-01T09:30:00-03:00',
        ])->assertUnprocessable();

        $this->showAsRequester($created['id'])->assertOk()->assertExactJson(['data' => $created]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function decidedStatuses(): iterable
    {
        yield 'Aprovado' => ['approved'];
        yield 'Cancelado' => ['cancelled'];
    }

    #[DataProvider('decidedStatuses')]
    public function test_travel_order_with_decision_is_not_edited(string $status): void
    {
        Exceptions::fake();
        $created = $this->createTravelOrderAsRequester();
        $this->decide($created['id'], $status);

        $response = $this->editAsRequester($created['id'], ['destination_id' => 3304557]);

        $this->assertProblem(
            $response,
            409,
            'Conflito',
            'O Pedido de Viagem já recebeu uma Decisão e não está mais Solicitado.',
        );
        $this->showAsRequester($created['id'])->assertOk()->assertJsonPath('data.destination.id', 3550308);
        Exceptions::assertNothingReported();
    }

    public function test_requester_gets_not_found_for_travel_order_of_another_requester(): void
    {
        Exceptions::fake();
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->requesterToken(self::OTHER_REQUESTER))
            ->patchJson('/api/v1/travel-orders/'.$created['id'], ['destination_id' => 3304557]);

        $this->assertNotFoundProblem($response);
        $this->showAsRequester($created['id'])->assertOk()->assertJsonPath('data.destination.id', 3550308);
        Exceptions::assertNothingReported();
    }

    public function test_another_requester_gets_not_found_instead_of_conflict_for_travel_order_with_decision(): void
    {
        $created = $this->createTravelOrderAsRequester();
        $this->decide($created['id'], 'approved');

        $response = $this->withToken($this->keycloak->requesterToken(self::OTHER_REQUESTER))
            ->patchJson('/api/v1/travel-orders/'.$created['id'], ['destination_id' => 3304557]);

        $this->assertNotFoundProblem($response);
    }

    public function test_administrator_does_not_edit_travel_order_of_another_requester(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->administratorToken())
            ->patchJson('/api/v1/travel-orders/'.$created['id'], ['destination_id' => 3304557]);

        $this->assertNotFoundProblem($response);
        $this->showAsRequester($created['id'])->assertOk()->assertJsonPath('data.destination.id', 3550308);
    }

    public function test_administrator_edits_own_travel_order(): void
    {
        /** @var string $id */
        $id = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders', ['destination_id' => 3550308, 'departure_at' => '2027-03-15T09:30:00-03:00'])
            ->assertCreated()
            ->json('data.id');

        $response = $this->withToken($this->keycloak->administratorToken())
            ->patchJson('/api/v1/travel-orders/'.$id, ['destination_id' => 3304557]);

        $response->assertOk()->assertJsonPath('data.destination.id', 3304557);
    }

    /**
     * O repositório trava o pedido ao carregá-lo (FOR UPDATE) só dentro de uma transação: é ela que
     * impede uma Decisão simultânea de ser apagada quando a edição grava o pedido.
     */
    public function test_edit_loads_and_saves_the_travel_order_in_one_transaction(): void
    {
        $created = $this->createTravelOrderAsRequester();
        $repository = new class($this->app->make(TravelOrderRepository::class)) implements TravelOrderRepository
        {
            /** @var list<int> */
            public array $transactionLevels = [];

            public function __construct(private readonly TravelOrderRepository $repository) {}

            public function nextIdentity(): TravelOrderId
            {
                return $this->repository->nextIdentity();
            }

            public function save(TravelOrder $travelOrder): void
            {
                $this->transactionLevels[] = DB::transactionLevel();
                $this->repository->save($travelOrder);
            }

            public function find(TravelOrderId $id): ?TravelOrder
            {
                $this->transactionLevels[] = DB::transactionLevel();

                return $this->repository->find($id);
            }
        };
        $this->app->instance(TravelOrderRepository::class, $repository);
        $levelOutsideTheEdit = DB::transactionLevel();

        $this->editAsRequester($created['id'], ['destination_id' => 3304557])->assertOk();

        $this->assertSame([$levelOutsideTheEdit + 1, $levelOutsideTheEdit + 1], $repository->transactionLevels);
    }

    public function test_travel_order_that_does_not_exist_is_not_found(): void
    {
        $response = $this->editAsRequester('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f', ['destination_id' => 3304557]);

        $this->assertNotFoundProblem($response);
    }

    public function test_identifier_that_is_not_a_uuid_is_not_found(): void
    {
        $response = $this->editAsRequester('1', ['destination_id' => 3304557]);

        $this->assertNotFoundProblem($response);
    }

    public function test_editing_travel_order_requires_access_token(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->patchJson('/api/v1/travel-orders/'.$created['id'], ['destination_id' => 3304557]);

        $this->assertUnauthorized($response);
    }

    /**
     * Cria um Pedido de Viagem como o Solicitante padrão e devolve o pedido da resposta.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createTravelOrderAsRequester(array $overrides = []): array
    {
        /** @var array<string, mixed> $travelOrder */
        $travelOrder = $this->withToken($this->keycloak->requesterToken())
            ->postJson('/api/v1/travel-orders', [
                'destination_id' => 3550308,
                'departure_at' => '2027-03-15T09:30:00-03:00',
                'return_at' => '2027-03-20T18:00:00-03:00',
                ...$overrides,
            ])
            ->assertCreated()
            ->json('data');

        $this->withoutToken();

        return $travelOrder;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function editAsRequester(string $id, array $changes): TestResponse
    {
        return $this->withToken($this->keycloak->requesterToken())->patchJson('/api/v1/travel-orders/'.$id, $changes);
    }

    /**
     * Registra uma Decisão direto no banco, enquanto a API ainda não tem as rotas de Decisão.
     */
    private function decide(string $id, string $status): void
    {
        DB::table('travel_orders')->where('uuid', $id)->update([
            'status' => $status,
            'decided_by_id' => 'a1b2c3d4-0000-4000-8000-0000000000ad',
            'decided_by_name' => 'Ana Lima',
            'decided_at' => '2027-03-10 12:00:00',
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function showAsRequester(string $id): TestResponse
    {
        return $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders/'.$id);
    }

    /**
     * Verifica o Problem Details de validação com exatamente uma mensagem para cada campo informado.
     *
     * @param  TestResponse<Response>  $response
     * @param  array<string, string>  $messages
     */
    private function assertValidationProblem(TestResponse $response, array $messages): void
    {
        $this->assertProblem($response, 422, 'Dados inválidos', 'Um ou mais campos são inválidos.', [
            'errors' => array_map(fn (string $message) => [$message], $messages),
        ]);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertNotFoundProblem(TestResponse $response): void
    {
        $this->assertProblem($response, 404, 'Recurso não encontrado', 'O recurso solicitado não foi encontrado.');
    }
}
