<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\Support\DecisionEventContract;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

/**
 * Contrato do evento de Decisão: os eventos gravados no outbox e os exemplos seguem o JSON Schema
 * versionado em contracts/events, e o schema recusa eventos que quebram o contrato. Os testes de
 * DecideTravelOrderTest também conferem contra o schema todo evento que leem do outbox.
 */
class TravelOrderDecisionEventContractTest extends TestCase
{
    use DecisionEventContract;
    use RefreshDatabase;

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_every_decision_event_recorded_in_the_outbox_follows_the_schema(): void
    {
        $roundTrip = $this->createTravelOrder(['destination_id' => 3550308, 'departure_at' => '2027-03-15T09:30:00-03:00', 'return_at' => '2027-03-20T18:00:00-03:00']);
        $oneWay = $this->createTravelOrder(['destination_id' => 3304557, 'departure_at' => '2027-04-02T08:00:00-03:00']);

        $this->withToken($this->keycloak->administratorToken())->postJson("/api/v1/travel-orders/{$roundTrip}/approve")->assertOk();
        $this->withToken($this->keycloak->administratorToken())->postJson("/api/v1/travel-orders/{$oneWay}/cancel")->assertOk();

        $payloads = DB::table('outbox_events')->orderBy('id')->pluck('payload')->all();
        $this->assertCount(2, $payloads);
        foreach ($payloads as $payload) {
            $this->assertFollowsDecisionEventSchema((string) $payload);
        }
    }

    public function test_examples_in_the_schema_follow_the_schema(): void
    {
        $schema = $this->decisionEventSchema();
        $this->assertNotEmpty($schema->examples);

        foreach ($schema->examples as $example) {
            $this->assertFollowsDecisionEventSchema(json_encode($example, JSON_THROW_ON_ERROR));
        }
    }

    /**
     * Garante que o schema não é permissivo demais: cada alteração aqui deve tornar o exemplo inválido.
     *
     * @return iterable<string, array{callable(stdClass): void}>
     */
    public static function brokenEvents(): iterable
    {
        yield 'sem o e-mail do Solicitante' => [function (stdClass $event): void {
            unset($event->data->requester->email);
        }];
        yield 'tipo de evento desconhecido' => [function (stdClass $event): void {
            $event->event_type = 'TravelOrderEdited';
        }];
        yield 'versão de schema diferente' => [function (stdClass $event): void {
            $event->schema_version = 2;
        }];
        yield 'aprovação com status cancelado' => [function (stdClass $event): void {
            $event->data->travel_order->status = 'cancelled';
        }];
        yield 'data fora de UTC' => [function (stdClass $event): void {
            $event->occurred_at = '2027-03-11T05:15:00-03:00';
        }];
        yield 'sem a Decisão' => [function (stdClass $event): void {
            unset($event->data->decision);
        }];
        yield 'sem o Destino' => [function (stdClass $event): void {
            unset($event->data->travel_order->destination);
        }];
    }

    /**
     * @param  callable(stdClass): void  $break
     */
    #[DataProvider('brokenEvents')]
    public function test_schema_rejects_event_that_breaks_the_contract(callable $break): void
    {
        /** @var stdClass $event cópia profunda do primeiro exemplo (aprovação) */
        $event = json_decode(json_encode($this->decisionEventSchema()->examples[0], JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        $break($event);

        $result = $this->validateDecisionEvent($event);

        $this->assertFalse($result->isValid());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createTravelOrder(array $data): string
    {
        $id = $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders', $data)
            ->assertCreated()
            ->json('data.id');
        $this->withoutToken();

        return (string) $id;
    }
}
