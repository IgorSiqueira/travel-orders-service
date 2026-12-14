<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DecisionEventContract;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;
use TravelOrders\Application\Outbox;
use TravelOrders\Domain\TravelOrder\TravelOrderDecided;

class DecideTravelOrderTest extends TestCase
{
    use DecisionEventContract;
    use RefreshDatabase;

    /** Claims de um segundo Administrador do realm. */
    private const ANOTHER_ADMINISTRATOR = [
        'sub' => 'a1b2c3d4-0000-4000-8000-0000000000ae',
        'name' => 'Davi Rocha',
        'email' => 'davi.rocha@example.com',
        'realm_access' => ['roles' => ['default-roles-travel-orders', 'travel-admin']],
    ];

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_administrator_approves_requested_travel_order(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->travelTo('2027-03-11 08:15:00');
        $response = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/approve');

        $response->assertOk()->assertExactJson(['data' => [
            ...$created,
            'status' => 'approved',
            'decision' => [
                'decided_by' => ['id' => 'a1b2c3d4-0000-4000-8000-0000000000ad', 'name' => 'Ana Lima'],
                'decided_at' => '2027-03-11T08:15:00Z',
            ],
            'updated_at' => '2027-03-11T08:15:00Z',
        ]]);
    }

    public function test_administrator_cancels_requested_travel_order(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->travelTo('2027-03-11 08:15:00');
        $response = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/cancel');

        $response->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.decision', [
                'decided_by' => ['id' => 'a1b2c3d4-0000-4000-8000-0000000000ad', 'name' => 'Ana Lima'],
                'decided_at' => '2027-03-11T08:15:00Z',
            ]);
    }

    public function test_approval_records_travel_order_approved_event_in_the_outbox(): void
    {
        $created = $this->createTravelOrderAsRequester();

        $this->travelTo('2027-03-11 08:15:00');
        $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/approve')
            ->assertOk();

        $events = $this->outboxEvents();
        $this->assertCount(1, $events);
        $this->assertTrue(Str::isUuid($events[0]->event_id));
        $this->assertSame('TravelOrderApproved', $events[0]->event_type);
        $this->assertSame('2027-03-11 08:15:00', $events[0]->occurred_at);
        $this->assertNull($events[0]->published_at, 'O evento deve ficar pendente para o relay publicar.');
        $this->assertSame(0, $events[0]->attempts);
        // assertEquals: a coluna JSON do MySQL não preserva a ordem das chaves.
        $this->assertEquals([
            'event_id' => $events[0]->event_id,
            'event_type' => 'TravelOrderApproved',
            'schema_version' => 1,
            'occurred_at' => '2027-03-11T08:15:00Z',
            'data' => [
                'travel_order' => [
                    'id' => $created['id'],
                    'destination' => ['id' => 3550308, 'name' => 'São Paulo', 'state' => 'SP'],
                    'departure_at' => '2027-03-15T12:30:00Z',
                    'return_at' => '2027-03-20T21:00:00Z',
                    'status' => 'approved',
                ],
                'requester' => [
                    'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
                    'name' => 'Bruno Costa',
                    'email' => 'bruno.costa@example.com',
                ],
                'decision' => [
                    'decided_by' => ['id' => 'a1b2c3d4-0000-4000-8000-0000000000ad', 'name' => 'Ana Lima'],
                    'decided_at' => '2027-03-11T08:15:00Z',
                ],
            ],
        ], $events[0]->payload);
    }

    public function test_cancellation_records_travel_order_cancelled_event_in_the_outbox(): void
    {
        $created = $this->createTravelOrderAs($this->keycloak->requesterToken(), returnAt: null);

        $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/cancel')
            ->assertOk();

        $events = $this->outboxEvents();
        $this->assertCount(1, $events);
        $this->assertSame('TravelOrderCancelled', $events[0]->event_type);
        $this->assertSame('TravelOrderCancelled', $events[0]->payload['event_type']);
        $this->assertSame('cancelled', $events[0]->payload['data']['travel_order']['status']);
        $this->assertNull($events[0]->payload['data']['travel_order']['return_at']);
    }

    public function test_each_decision_records_its_own_event(): void
    {
        $first = $this->createTravelOrderAsRequester();
        $second = $this->createTravelOrderAsRequester();

        $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/'.$first['id'].'/approve')->assertOk();
        $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/'.$second['id'].'/cancel')->assertOk();

        $events = $this->outboxEvents();
        $this->assertSame(['TravelOrderApproved', 'TravelOrderCancelled'], array_map(fn (object $event) => $event->event_type, $events));
        $this->assertSame([$first['id'], $second['id']], array_map(fn (object $event) => $event->payload['data']['travel_order']['id'], $events));
        $this->assertNotSame($events[0]->event_id, $events[1]->event_id);
    }

    #[DataProvider('decisions')]
    public function test_when_the_event_cannot_be_recorded_the_decision_is_not_recorded_either(string $decision): void
    {
        $created = $this->createTravelOrderAsRequester();
        $this->app->instance(Outbox::class, new class implements Outbox
        {
            public function record(TravelOrderDecided $event): void
            {
                throw new RuntimeException('Falha ao gravar no outbox');
            }
        });

        $response = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$decision);

        $response->assertStatus(500);
        $this->assertTravelOrderIsStillRequested($created['id']);
        $this->assertSame([], $this->outboxEvents());
    }

    #[DataProvider('decisionsAndResultingStatus')]
    public function test_decision_appears_when_requester_queries_the_travel_order(string $decision, string $status): void
    {
        $created = $this->createTravelOrderAsRequester();
        $this->travelTo('2027-03-11 08:15:00');
        $decided = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$decision)
            ->assertOk()
            ->json('data');

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders/'.$created['id']);

        $response->assertOk()->assertExactJson(['data' => $decided]);
        $response->assertJsonPath('data.status', $status);
    }

    #[DataProvider('decisions')]
    public function test_requester_without_administrator_role_cannot_decide(string $decision): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->withToken($this->keycloak->requesterToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$decision);

        $this->assertProblem($response, 403, 'Acesso negado', 'Só um Administrador pode aprovar ou cancelar um Pedido de Viagem.');
        $this->assertTravelOrderIsStillRequested($created['id']);
        $this->assertSame([], $this->outboxEvents());
    }

    #[DataProvider('decisions')]
    public function test_requester_without_administrator_role_cannot_decide_even_on_travel_order_that_does_not_exist(string $decision): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())
            ->postJson('/api/v1/travel-orders/5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f/'.$decision);

        $this->assertProblem($response, 403, 'Acesso negado', 'Só um Administrador pode aprovar ou cancelar um Pedido de Viagem.');
    }

    #[DataProvider('decisions')]
    public function test_administrator_cannot_decide_on_own_travel_order(string $decision): void
    {
        $created = $this->createTravelOrderAs($this->keycloak->administratorToken());

        $response = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$decision);

        $this->assertProblem($response, 403, 'Acesso negado', 'Você não pode aprovar nem cancelar um Pedido de Viagem do qual é o Solicitante.');
        $this->assertTravelOrderIsStillRequested($created['id']);
        $this->assertSame([], $this->outboxEvents());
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
    public function test_decision_on_travel_order_already_decided_is_a_conflict(string $firstDecision, string $secondDecision): void
    {
        $created = $this->createTravelOrderAsRequester();
        $this->travelTo('2027-03-11 08:15:00');
        $decided = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$firstDecision)
            ->assertOk()
            ->json('data');

        $this->travelTo('2027-03-12 10:00:00');
        $response = $this->withToken($this->keycloak->token(self::ANOTHER_ADMINISTRATOR))
            ->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$secondDecision);

        $this->assertProblem($response, 409, 'Conflito', 'O Pedido de Viagem já recebeu uma Decisão e não está mais Solicitado.');
        $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders/'.$created['id'])
            ->assertExactJson(['data' => $decided]);
        $this->assertCount(1, $this->outboxEvents(), 'Só a primeira Decisão grava evento.');
    }

    #[DataProvider('decisions')]
    public function test_refused_decisions_are_not_reported_as_errors(string $decision): void
    {
        Exceptions::fake();
        $own = $this->createTravelOrderAs($this->keycloak->administratorToken());
        $decided = $this->createTravelOrderAsRequester();
        $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/'.$decided['id'].'/'.$decision)->assertOk();

        $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders/'.$decided['id'].'/'.$decision)->assertForbidden();
        $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/'.$own['id'].'/'.$decision)->assertForbidden();
        $this->withToken($this->keycloak->token(self::ANOTHER_ADMINISTRATOR))->postJson('/api/v1/travel-orders/'.$decided['id'].'/'.$decision)->assertConflict();
        $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f/'.$decision)->assertNotFound();

        Exceptions::assertNothingReported();
    }

    #[DataProvider('decisions')]
    public function test_decision_on_travel_order_that_does_not_exist_is_not_found(string $decision): void
    {
        $response = $this->withToken($this->keycloak->administratorToken())
            ->postJson('/api/v1/travel-orders/5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f/'.$decision);

        $this->assertProblem($response, 404, 'Recurso não encontrado', 'O recurso solicitado não foi encontrado.');
    }

    #[DataProvider('decisions')]
    public function test_decision_with_identifier_that_is_not_a_uuid_is_not_found(string $decision): void
    {
        $response = $this->withToken($this->keycloak->administratorToken())->postJson('/api/v1/travel-orders/1/'.$decision);

        $this->assertProblem($response, 404, 'Recurso não encontrado', 'O recurso solicitado não foi encontrado.');
    }

    #[DataProvider('decisions')]
    public function test_decision_requires_access_token(string $decision): void
    {
        $created = $this->createTravelOrderAsRequester();

        $response = $this->postJson('/api/v1/travel-orders/'.$created['id'].'/'.$decision);

        $this->assertUnauthorized($response);
        $this->assertTravelOrderIsStillRequested($created['id']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function decisions(): iterable
    {
        yield 'aprovar' => ['approve'];
        yield 'cancelar' => ['cancel'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function decisionsAndResultingStatus(): iterable
    {
        yield 'aprovar' => ['approve', 'approved'];
        yield 'cancelar' => ['cancel', 'cancelled'];
    }

    /**
     * Eventos gravados no outbox, na ordem em que foram gravados, com o conteúdo já decodificado e
     * conferido contra o contrato do evento.
     *
     * @return list<object{event_id: string, event_type: string, occurred_at: string, published_at: ?string, attempts: int, payload: array<string, mixed>}>
     */
    private function outboxEvents(): array
    {
        /** @var list<object{event_id: string, event_type: string, occurred_at: string, published_at: ?string, attempts: int, payload: string}> $rows */
        $rows = DB::table('outbox_events')->orderBy('id')->get()->all();

        return array_map(function (object $row): object {
            $this->assertFollowsDecisionEventSchema($row->payload);

            /** @var array<string, mixed> $payload */
            $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);

            return (object) [
                'event_id' => $row->event_id,
                'event_type' => $row->event_type,
                'occurred_at' => $row->occurred_at,
                'published_at' => $row->published_at,
                'attempts' => $row->attempts,
                'payload' => $payload,
            ];
        }, $rows);
    }

    private function assertTravelOrderIsStillRequested(string $id): void
    {
        $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.decision', null);
    }

    /**
     * Cria um Pedido de Viagem como o Solicitante padrão e devolve o pedido da resposta.
     *
     * @return array<string, mixed>
     */
    private function createTravelOrderAsRequester(): array
    {
        return $this->createTravelOrderAs($this->keycloak->requesterToken());
    }

    /**
     * Cria um Pedido de Viagem com o token informado e devolve o pedido da resposta.
     *
     * @return array<string, mixed>
     */
    private function createTravelOrderAs(string $token, ?string $returnAt = '2027-03-20T18:00:00-03:00'): array
    {
        /** @var array<string, mixed> $travelOrder */
        $travelOrder = $this->withToken($token)
            ->postJson('/api/v1/travel-orders', [
                'destination_id' => 3550308,
                'departure_at' => '2027-03-15T09:30:00-03:00',
                'return_at' => $returnAt,
            ])
            ->assertCreated()
            ->json('data');

        $this->withoutToken();

        return $travelOrder;
    }
}
