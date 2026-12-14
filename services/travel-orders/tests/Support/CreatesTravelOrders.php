<?php

namespace Tests\Support;

/**
 * Prepara Pedidos de Viagem pela API, como um cliente faria: cria o pedido e toma a Decisão
 * sobre ele. Cada chamada deixa a requisição seguinte sem token.
 *
 * A classe que usa o trait atribui $keycloak no setUp, com FakeKeycloak::fake().
 */
trait CreatesTravelOrders
{
    /** Claims de um segundo Solicitante do realm, além do Solicitante padrão do FakeKeycloak. */
    private const OTHER_REQUESTER = [
        'sub' => 'a1b2c3d4-0000-4000-8000-000000000002',
        'name' => 'Carla Dias',
        'email' => 'carla.dias@example.com',
    ];

    /** Destino padrão dos pedidos criados aqui, do Catálogo de Destinos. */
    private const SAO_PAULO = 3550308;

    private FakeKeycloak $keycloak;

    /**
     * Cria um Pedido de Viagem como o Solicitante padrão e devolve o pedido da resposta.
     *
     * @param  array<string, mixed>  $overrides  campos que substituem os padrão
     * @return array<string, mixed>
     */
    protected function createTravelOrderAsRequester(array $overrides = []): array
    {
        return $this->createTravelOrderAs($this->keycloak->requesterToken(), $overrides);
    }

    /**
     * Cria um Pedido de Viagem como o outro Solicitante (OTHER_REQUESTER) e devolve o pedido da resposta.
     *
     * @param  array<string, mixed>  $overrides  campos que substituem os padrão
     * @return array<string, mixed>
     */
    protected function createTravelOrderAsOtherRequester(array $overrides = []): array
    {
        return $this->createTravelOrderAs($this->keycloak->requesterToken(self::OTHER_REQUESTER), $overrides);
    }

    /**
     * Cria um Pedido de Viagem com o token informado, cuja Pessoa passa a ser o Solicitante, e
     * devolve o pedido da resposta. Sem $overrides, é uma ida e volta para São Paulo.
     *
     * @param  array<string, mixed>  $overrides  campos que substituem os padrão
     * @return array<string, mixed>
     */
    protected function createTravelOrderAs(string $token, array $overrides = []): array
    {
        /** @var array<string, mixed> $travelOrder */
        $travelOrder = $this->withToken($token)
            ->postJson('/api/v1/travel-orders', [
                'destination_id' => self::SAO_PAULO,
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
     * O Administrador toma a Decisão pela API: aprova (`approve`) ou cancela (`cancel`) o pedido.
     *
     * @param  'approve'|'cancel'  $decision
     */
    protected function decide(string $id, string $decision): void
    {
        $this->withToken($this->keycloak->administratorToken())
            ->postJson("/api/v1/travel-orders/{$id}/{$decision}")
            ->assertOk();

        $this->withoutToken();
    }
}
