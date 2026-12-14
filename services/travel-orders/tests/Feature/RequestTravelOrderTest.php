<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

class RequestTravelOrderTest extends TestCase
{
    use RefreshDatabase;

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed a cada teste: o Destino precisa existir no Catálogo, independentemente da ordem dos testes.
        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_requester_creates_requested_travel_order(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders', [
            'destination_id' => 3550308,
            'departure_at' => '2027-03-15T09:30:00-03:00',
            'return_at' => '2027-03-20T18:00:00-03:00',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id']])
            ->assertJson(['data' => [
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
            ]]);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $response->json('data.id'),
        );
    }

    public function test_one_way_travel_order_without_return_is_created(): void
    {
        $response = $this->requestTravelOrder(['return_at' => null]);

        $response->assertCreated()->assertJsonPath('data.return_at', null);
    }

    public function test_travel_order_without_return_field_is_created_as_one_way(): void
    {
        $response = $this->requestTravelOrder(except: 'return_at');

        $response->assertCreated()->assertJsonPath('data.return_at', null);
    }

    public function test_requester_data_comes_from_the_token_and_not_from_the_request_body(): void
    {
        $response = $this->requestTravelOrder([
            'requester' => ['id' => 'outra-pessoa', 'name' => 'Outra Pessoa', 'email' => 'outra@example.com'],
            'requester_name' => 'Outra Pessoa',
        ]);

        $response->assertCreated()->assertJsonPath('data.requester', [
            'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
            'name' => 'Bruno Costa',
            'email' => 'bruno.costa@example.com',
        ]);
    }

    public function test_status_sent_in_the_request_body_is_ignored(): void
    {
        $response = $this->requestTravelOrder(['status' => 'approved']);

        $response->assertCreated()->assertJsonPath('data.status', 'requested');
    }

    public function test_creating_travel_order_requires_access_token(): void
    {
        $response = $this->postJson('/api/v1/travel-orders', $this->validPayload());

        $this->assertUnauthorized($response);
    }

    public function test_destination_is_required(): void
    {
        $response = $this->requestTravelOrder(except: 'destination_id');

        $this->assertValidationProblem($response, ['destination_id' => 'O campo Destino é obrigatório.']);
    }

    public function test_destination_outside_the_catalog_is_rejected(): void
    {
        $response = $this->requestTravelOrder(['destination_id' => 9999999]);

        $this->assertValidationProblem($response, ['destination_id' => 'O Destino informado não está no Catálogo de Destinos.']);
    }

    public function test_destination_typed_as_free_text_is_rejected(): void
    {
        $response = $this->requestTravelOrder(['destination_id' => 'Soa Paulo']);

        $this->assertValidationProblem($response, ['destination_id' => 'O campo Destino deve ser um número inteiro.']);
    }

    public function test_departure_is_required(): void
    {
        $response = $this->requestTravelOrder(except: 'departure_at');

        $this->assertValidationProblem($response, ['departure_at' => 'O campo Ida é obrigatório.']);
    }

    public function test_departure_at_the_current_time_is_rejected(): void
    {
        $response = $this->requestTravelOrder(['departure_at' => '2027-03-10T09:00:00-03:00', 'return_at' => null]);

        $this->assertValidationProblem($response, ['departure_at' => 'A Ida deve ser no futuro.']);
    }

    public function test_departure_in_the_past_is_rejected(): void
    {
        $response = $this->requestTravelOrder(['departure_at' => '2027-03-01T09:00:00Z', 'return_at' => null]);

        $this->assertValidationProblem($response, ['departure_at' => 'A Ida deve ser no futuro.']);
    }

    public function test_departure_one_second_in_the_future_is_accepted(): void
    {
        $response = $this->requestTravelOrder(['departure_at' => '2027-03-10T12:00:01Z', 'return_at' => null]);

        $response->assertCreated()->assertJsonPath('data.departure_at', '2027-03-10T12:00:01Z');
    }

    public function test_return_at_the_same_time_as_departure_is_rejected(): void
    {
        $response = $this->requestTravelOrder([
            'departure_at' => '2027-03-15T09:30:00-03:00',
            'return_at' => '2027-03-15T12:30:00Z',
        ]);

        $this->assertValidationProblem($response, ['return_at' => 'A Volta deve ser posterior à Ida.']);
    }

    public function test_return_before_departure_is_rejected(): void
    {
        $response = $this->requestTravelOrder([
            'departure_at' => '2027-03-15T09:30:00-03:00',
            'return_at' => '2027-03-14T09:30:00-03:00',
        ]);

        $this->assertValidationProblem($response, ['return_at' => 'A Volta deve ser posterior à Ida.']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesWithoutTimezone(): iterable
    {
        yield 'data e hora sem fuso' => ['2027-03-15T09:30:00'];
        yield 'data e hora separadas por espaço' => ['2027-03-15 09:30:00'];
        yield 'só a data' => ['2027-03-15'];
        yield 'formato brasileiro' => ['15/03/2027 09:30'];
        yield 'texto qualquer' => ['amanhã'];
    }

    #[DataProvider('datesWithoutTimezone')]
    public function test_departure_without_timezone_is_rejected(string $departure): void
    {
        $response = $this->requestTravelOrder(['departure_at' => $departure, 'return_at' => null]);

        $this->assertValidationProblem($response, [
            'departure_at' => 'O campo Ida deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
        ]);
    }

    #[DataProvider('datesWithoutTimezone')]
    public function test_return_without_timezone_is_rejected(string $return): void
    {
        $response = $this->requestTravelOrder(['return_at' => $return]);

        $this->assertValidationProblem($response, [
            'return_at' => 'O campo Volta deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function impossibleDates(): iterable
    {
        yield 'dia que não existe' => ['2027-02-30T09:30:00Z'];
        yield 'hora que não existe' => ['2027-03-15T25:00:00Z'];
        yield 'fuso que não existe' => ['2027-03-15T09:30:00+15:00'];
    }

    #[DataProvider('impossibleDates')]
    public function test_impossible_departure_is_rejected(string $departure): void
    {
        $response = $this->requestTravelOrder(['departure_at' => $departure, 'return_at' => null]);

        $this->assertValidationProblem($response, [
            'departure_at' => 'O campo Ida deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
        ]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedIso8601Formats(): iterable
    {
        yield 'UTC com Z' => ['2027-03-15T12:30:00Z', '2027-03-15T12:30:00Z'];
        yield 'fuso negativo' => ['2027-03-15T09:30:00-03:00', '2027-03-15T12:30:00Z'];
        yield 'fuso positivo sem dois-pontos' => ['2027-03-15T14:30:00+0200', '2027-03-15T12:30:00Z'];
        yield 'sem segundos' => ['2027-03-15T09:30-03:00', '2027-03-15T12:30:00Z'];
        yield 'com milissegundos, como o toISOString do JavaScript' => ['2027-03-15T12:30:00.000Z', '2027-03-15T12:30:00Z'];
        yield 'virada de dia ao converter para UTC' => ['2027-03-15T22:30:00-03:00', '2027-03-16T01:30:00Z'];
    }

    #[DataProvider('acceptedIso8601Formats')]
    public function test_departure_in_iso8601_with_timezone_is_returned_in_utc(string $departure, string $expectedUtc): void
    {
        $response = $this->requestTravelOrder(['departure_at' => $departure, 'return_at' => null]);

        $response->assertCreated()->assertJsonPath('data.departure_at', $expectedUtc);
    }

    public function test_every_invalid_field_is_reported_at_once(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders', [
            'destination_id' => 9999999,
            'return_at' => '2027-03-20',
        ]);

        $this->assertValidationProblem($response, [
            'destination_id' => 'O Destino informado não está no Catálogo de Destinos.',
            'departure_at' => 'O campo Ida é obrigatório.',
            'return_at' => 'O campo Volta deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
        ]);
    }

    /**
     * Cria um Pedido de Viagem como Solicitante, com um corpo válido alterado pelos campos informados.
     *
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    private function requestTravelOrder(array $overrides = [], ?string $except = null): TestResponse
    {
        $payload = [...$this->validPayload(), ...$overrides];
        unset($payload[$except]);

        return $this->withToken($this->keycloak->requesterToken())->postJson('/api/v1/travel-orders', $payload);
    }

    /**
     * @return array{destination_id: int, departure_at: string, return_at: string}
     */
    private function validPayload(): array
    {
        return [
            'destination_id' => 3550308,
            'departure_at' => '2027-03-15T09:30:00-03:00',
            'return_at' => '2027-03-20T18:00:00-03:00',
        ];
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
}
