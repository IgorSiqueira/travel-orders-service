<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

class ListTravelOrdersTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_REQUESTER = [
        'sub' => 'a1b2c3d4-0000-4000-8000-000000000002',
        'name' => 'Carla Dias',
        'email' => 'carla.dias@example.com',
    ];

    private const SAO_PAULO = 3550308;

    private const RIO_DE_JANEIRO = 3304557;

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();
    }

    public function test_requester_lists_only_own_travel_orders_in_the_same_format_of_the_query(): void
    {
        $own = $this->createTravelOrder();
        $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders');

        $response->assertOk()->assertJsonPath('data', [$own]);
    }

    public function test_requester_without_travel_orders_gets_an_empty_page(): void
    {
        $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders');

        $response->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 15, 'total' => 0, 'last_page' => 1]);
    }

    public function test_administrator_lists_own_travel_orders_alongside_those_of_requesters(): void
    {
        $ofRequester = $this->createTravelOrder();
        $this->travelTo('2027-03-10 13:00:00');
        $own = $this->createTravelOrderAs($this->keycloak->administratorToken());

        $all = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders');
        $onlyOwn = $this->withToken($this->keycloak->administratorToken())
            ->getJson('/api/v1/travel-orders?requester_id=a1b2c3d4-0000-4000-8000-0000000000ad');

        $all->assertOk()->assertJsonPath('data.*.id', [$own['id'], $ofRequester['id']]);
        $onlyOwn->assertOk()->assertJsonPath('data.*.id', [$own['id']]);
    }

    public function test_edited_travel_order_is_listed_and_filtered_by_its_current_data(): void
    {
        $created = $this->createTravelOrder(['destination_id' => self::SAO_PAULO, 'departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-05T10:00:00Z']);
        $this->travelTo('2027-03-11 08:00:00');
        $edited = $this->withToken($this->keycloak->requesterToken())
            ->patchJson('/api/v1/travel-orders/'.$created['id'], ['destination_id' => self::RIO_DE_JANEIRO, 'return_at' => null])
            ->assertOk()
            ->json('data');
        $this->withoutToken();

        // Sem a Volta, o pedido passa a ser só de ida: entra na faixa pela Ida, e não mais pela Volta.
        $byNewDestination = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?destination=rio%20de%20jan');
        $byOldReturn = $this->listTravelPeriod('2027-04-03T00:00:00Z', '2027-04-10T00:00:00Z');
        $byDeparture = $this->listTravelPeriod('2027-04-01T00:00:00Z', '2027-04-01T23:59:59Z');

        $byNewDestination->assertOk()->assertJsonPath('data', [$edited]);
        $byOldReturn->assertJsonPath('data', []);
        $byDeparture->assertJsonPath('data.*.id', [$created['id']]);
    }

    public function test_administrator_lists_travel_orders_of_all_requesters(): void
    {
        $first = $this->createTravelOrder();
        $this->travelTo('2027-03-10 13:00:00');
        $second = $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders');

        $response->assertOk()->assertJsonPath('data', [$second, $first]);
    }

    public function test_travel_orders_are_listed_from_the_most_recently_created(): void
    {
        $oldest = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => null]);
        $this->travelTo('2027-03-11 12:00:00');
        $newest = $this->createTravelOrder(['departure_at' => '2027-03-20T10:00:00Z', 'return_at' => null]);
        $this->travelTo('2027-03-10 18:00:00');
        $middle = $this->createTravelOrder(['departure_at' => '2027-03-25T10:00:00Z', 'return_at' => null]);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders');

        $this->assertSame([$newest['id'], $middle['id'], $oldest['id']], $response->json('data.*.id'));
    }

    public function test_sort_by_departure_lists_the_next_trips_first(): void
    {
        $later = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => null]);
        $this->travelTo('2027-03-10 13:00:00');
        $sooner = $this->createTravelOrder(['departure_at' => '2027-03-20T10:00:00Z', 'return_at' => null]);
        $this->travelTo('2027-03-10 14:00:00');
        $middle = $this->createTravelOrder(['departure_at' => '2027-03-25T10:00:00Z', 'return_at' => null]);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?sort=departure_at');

        $this->assertSame([$sooner['id'], $middle['id'], $later['id']], $response->json('data.*.id'));
    }

    public function test_listing_is_paginated_with_fifteen_travel_orders_per_page_by_default(): void
    {
        $this->createTravelOrders(16);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders');

        $response->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 15, 'total' => 16, 'last_page' => 2])
            ->assertJsonPath('links', [
                'first' => url('/api/v1/travel-orders?page=1'),
                'last' => url('/api/v1/travel-orders?page=2'),
                'prev' => null,
                'next' => url('/api/v1/travel-orders?page=2'),
            ]);
    }

    public function test_page_and_per_page_choose_the_slice_of_the_listing(): void
    {
        $created = $this->createTravelOrders(5);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?per_page=2&page=2');

        $response->assertOk()
            ->assertJsonPath('meta', ['current_page' => 2, 'per_page' => 2, 'total' => 5, 'last_page' => 3]);
        // Do mais recente para o mais antigo: a segunda página tem o 3º e o 2º pedidos criados.
        $this->assertSame([$created[2]['id'], $created[1]['id']], $response->json('data.*.id'));
    }

    public function test_pagination_links_keep_the_filters_of_the_query(): void
    {
        $this->createTravelOrders(3);

        $response = $this->withToken($this->keycloak->requesterToken())
            ->getJson('/api/v1/travel-orders?status=requested&per_page=1&page=2');

        $response->assertOk()
            ->assertJsonPath('links.next', url('/api/v1/travel-orders?status=requested&per_page=1&page=3'))
            ->assertJsonPath('links.prev', url('/api/v1/travel-orders?status=requested&per_page=1&page=1'));
    }

    public function test_page_beyond_the_last_one_is_empty(): void
    {
        $this->createTravelOrders(2);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?page=5');

        $response->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['current_page' => 5, 'per_page' => 15, 'total' => 2, 'last_page' => 1]);
    }

    public function test_per_page_accepts_up_to_one_hundred_travel_orders(): void
    {
        $this->createTravelOrders(2);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?per_page=100');

        $response->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    #[DataProvider('statuses')]
    public function test_status_filter_lists_only_travel_orders_with_the_status(string $status): void
    {
        $byStatus = ['requested' => $this->createTravelOrder()];
        $byStatus['approved'] = $this->createTravelOrder();
        $this->decide($byStatus['approved']['id'], 'approved');
        $byStatus['cancelled'] = $this->createTravelOrder();
        $this->decide($byStatus['cancelled']['id'], 'cancelled');

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?status='.$status);

        $response->assertOk()
            ->assertJsonPath('data.*.id', [$byStatus[$status]['id']])
            ->assertJsonPath('data.0.status', $status);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statuses(): iterable
    {
        yield 'Solicitado' => ['requested'];
        yield 'Aprovado' => ['approved'];
        yield 'Cancelado' => ['cancelled'];
    }

    public function test_listed_travel_order_shows_its_decision(): void
    {
        $approved = $this->createTravelOrder();
        $this->decide($approved['id'], 'approved');

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders');

        $response->assertOk()->assertJsonPath('data.0.decision', [
            'decided_by' => ['id' => 'a1b2c3d4-0000-4000-8000-0000000000ad', 'name' => 'Ana Lima'],
            'decided_at' => '2027-03-10T12:00:00Z',
        ]);
    }

    public function test_destination_id_filter_lists_travel_orders_to_the_destination(): void
    {
        $toSaoPaulo = $this->createTravelOrder(['destination_id' => self::SAO_PAULO]);
        $this->createTravelOrder(['destination_id' => self::RIO_DE_JANEIRO]);

        $response = $this->withToken($this->keycloak->requesterToken())
            ->getJson('/api/v1/travel-orders?destination_id='.self::SAO_PAULO);

        $response->assertOk()->assertJsonPath('data.*.id', [$toSaoPaulo['id']]);
    }

    public function test_destination_filter_finds_part_of_the_name_ignoring_accents_and_case(): void
    {
        $toSaoPaulo = $this->createTravelOrder(['destination_id' => self::SAO_PAULO]);
        $this->createTravelOrder(['destination_id' => self::RIO_DE_JANEIRO]);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?destination=SAO%20PAU');

        $response->assertOk()->assertJsonPath('data.*.id', [$toSaoPaulo['id']]);
    }

    public function test_destination_filter_treats_like_wildcards_as_plain_text(): void
    {
        $this->createTravelOrder(['destination_id' => self::SAO_PAULO]);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?destination=%25');

        $response->assertOk()->assertJsonPath('data', []);
    }

    #[DataProvider('filtersWithZero')]
    public function test_filter_with_zero_still_filters(string $query): void
    {
        $this->createTravelOrder();

        $response = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders?'.$query);

        $response->assertOk()->assertJsonPath('data', []);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filtersWithZero(): iterable
    {
        yield 'destination_id' => ['destination_id=0'];
        yield 'destination' => ['destination=0'];
        yield 'requester_id' => ['requester_id=0'];
    }

    public function test_administrator_filters_travel_orders_by_requester(): void
    {
        $this->createTravelOrder();
        $ofOtherRequester = $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->administratorToken())
            ->getJson('/api/v1/travel-orders?requester_id='.self::OTHER_REQUESTER['sub']);

        $response->assertOk()->assertJsonPath('data.*.id', [$ofOtherRequester['id']]);
    }

    public function test_requester_filter_does_not_widen_what_a_requester_sees(): void
    {
        $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->requesterToken())
            ->getJson('/api/v1/travel-orders?requester_id='.self::OTHER_REQUESTER['sub']);

        $response->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_requester_filtering_by_own_id_sees_own_travel_orders(): void
    {
        $own = $this->createTravelOrder();
        $this->createTravelOrder(requester: self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->requesterToken())
            ->getJson('/api/v1/travel-orders?requester_id=a1b2c3d4-0000-4000-8000-000000000001');

        $response->assertOk()->assertJsonPath('data.*.id', [$own['id']]);
    }

    public function test_creation_filter_lists_travel_orders_created_within_the_range_including_the_limits(): void
    {
        $this->travelTo('2027-03-10 11:59:59');
        $this->createTravelOrder();
        $this->travelTo('2027-03-10 12:00:00');
        $atTheStart = $this->createTravelOrder();
        $this->travelTo('2027-03-11 02:59:59');
        $atTheEnd = $this->createTravelOrder();
        $this->travelTo('2027-03-11 03:00:00');
        $this->createTravelOrder();

        // O dia 10 de março inteiro no horário de Brasília (UTC-3), de 09:00 até 23:59:59 nesse fuso.
        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?'.http_build_query([
            'created_from' => '2027-03-10T09:00:00-03:00',
            'created_to' => '2027-03-10T23:59:59-03:00',
        ]));

        $response->assertOk()->assertJsonPath('data.*.id', [$atTheEnd['id'], $atTheStart['id']]);
    }

    public function test_creation_filter_accepts_only_one_of_the_limits(): void
    {
        $this->travelTo('2027-03-10 12:00:00');
        $older = $this->createTravelOrder();
        $this->travelTo('2027-03-12 12:00:00');
        $newer = $this->createTravelOrder();

        $from = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?created_from=2027-03-11T00:00:00Z');
        $to = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?created_to=2027-03-11T00:00:00Z');

        $from->assertOk()->assertJsonPath('data.*.id', [$newer['id']]);
        $to->assertOk()->assertJsonPath('data.*.id', [$older['id']]);
    }

    public function test_travel_period_filter_lists_round_trips_that_overlap_the_range(): void
    {
        $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-09T23:59:59Z']);
        $returnsOnTheStart = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-10T00:00:00Z']);
        $overlapsTheStart = $this->createTravelOrder(['departure_at' => '2027-04-05T10:00:00Z', 'return_at' => '2027-04-12T10:00:00Z']);
        $inside = $this->createTravelOrder(['departure_at' => '2027-04-12T10:00:00Z', 'return_at' => '2027-04-15T10:00:00Z']);
        $overlapsTheEnd = $this->createTravelOrder(['departure_at' => '2027-04-18T10:00:00Z', 'return_at' => '2027-04-25T10:00:00Z']);
        $coversTheRange = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-30T10:00:00Z']);
        $departsOnTheEnd = $this->createTravelOrder(['departure_at' => '2027-04-20T23:59:59Z', 'return_at' => '2027-04-25T10:00:00Z']);
        $this->createTravelOrder(['departure_at' => '2027-04-21T00:00:00Z', 'return_at' => '2027-04-25T10:00:00Z']);

        $response = $this->listTravelPeriod('2027-04-10T00:00:00Z', '2027-04-20T23:59:59Z');

        $this->assertEqualsCanonicalizing(
            [$returnsOnTheStart['id'], $overlapsTheStart['id'], $inside['id'], $overlapsTheEnd['id'], $coversTheRange['id'], $departsOnTheEnd['id']],
            $response->json('data.*.id'),
        );
    }

    public function test_travel_period_filter_lists_one_way_travel_orders_departing_within_the_range(): void
    {
        $this->createTravelOrder(['departure_at' => '2027-04-09T23:59:59Z', 'return_at' => null]);
        $departsOnTheStart = $this->createTravelOrder(['departure_at' => '2027-04-10T00:00:00Z', 'return_at' => null]);
        $inside = $this->createTravelOrder(['departure_at' => '2027-04-15T10:00:00Z', 'return_at' => null]);
        $departsOnTheEnd = $this->createTravelOrder(['departure_at' => '2027-04-20T23:59:59Z', 'return_at' => null]);
        $this->createTravelOrder(['departure_at' => '2027-04-21T00:00:00Z', 'return_at' => null]);

        $response = $this->listTravelPeriod('2027-04-10T00:00:00Z', '2027-04-20T23:59:59Z');

        $this->assertEqualsCanonicalizing(
            [$departsOnTheStart['id'], $inside['id'], $departsOnTheEnd['id']],
            $response->json('data.*.id'),
        );
    }

    public function test_travel_period_filter_converts_the_range_to_utc(): void
    {
        $departsLateOnTheFifteenthInBrasilia = $this->createTravelOrder(['departure_at' => '2027-04-15T22:00:00-03:00', 'return_at' => null]);
        $this->createTravelOrder(['departure_at' => '2027-04-16T10:00:00-03:00', 'return_at' => null]);

        $response = $this->listTravelPeriod('2027-04-15T00:00:00-03:00', '2027-04-15T23:59:59-03:00');

        $response->assertOk()->assertJsonPath('data.*.id', [$departsLateOnTheFifteenthInBrasilia['id']]);
    }

    /**
     * @param  array<string, string|null>  $earlier  pedido no segundo da data inicial, que fica antes dela
     * @param  array<string, string|null>  $later  pedido no segundo seguinte
     */
    #[DataProvider('rangeStartsWithFractionOfSecond')]
    public function test_range_start_with_fraction_of_second_does_not_include_the_whole_second_before_it(string $query, array $earlier, array $later): void
    {
        $this->travelTo('2027-03-10 12:00:00');
        $this->createTravelOrder($earlier);
        $this->travelTo('2027-03-10 12:00:01');
        $expected = $this->createTravelOrder($later);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?'.$query);

        $response->assertOk()->assertJsonPath('data.*.id', [$expected['id']]);
    }

    /**
     * @return iterable<string, array{string, array<string, string|null>, array<string, string|null>}>
     */
    public static function rangeStartsWithFractionOfSecond(): iterable
    {
        yield 'data inicial da criação' => ['created_from=2027-03-10T12:00:00.5Z', [], []];
        yield 'pedido com Volta' => [
            'travel_from=2027-04-10T00:00:00.5Z',
            ['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-10T00:00:00Z'],
            ['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-10T00:00:01Z'],
        ];
        yield 'pedido só de ida' => [
            'travel_from=2027-04-10T00:00:00.5Z',
            ['departure_at' => '2027-04-10T00:00:00Z', 'return_at' => null],
            ['departure_at' => '2027-04-10T00:00:01Z', 'return_at' => null],
        ];
    }

    public function test_travel_period_filter_with_only_the_start_lists_trips_that_end_from_it_on(): void
    {
        $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-05T10:00:00Z']);
        $returnsAfterTheStart = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-04-12T10:00:00Z']);
        $this->createTravelOrder(['departure_at' => '2027-04-05T10:00:00Z', 'return_at' => null]);
        $departsAfterTheStart = $this->createTravelOrder(['departure_at' => '2027-05-20T10:00:00Z', 'return_at' => null]);

        $response = $this->listTravelPeriod(from: '2027-04-10T00:00:00Z');

        $this->assertEqualsCanonicalizing([$returnsAfterTheStart['id'], $departsAfterTheStart['id']], $response->json('data.*.id'));
    }

    public function test_travel_period_filter_with_only_the_end_lists_trips_that_depart_until_it(): void
    {
        $roundTrip = $this->createTravelOrder(['departure_at' => '2027-04-01T10:00:00Z', 'return_at' => '2027-05-05T10:00:00Z']);
        $oneWay = $this->createTravelOrder(['departure_at' => '2027-04-05T10:00:00Z', 'return_at' => null]);
        $this->createTravelOrder(['departure_at' => '2027-04-21T10:00:00Z', 'return_at' => '2027-04-25T10:00:00Z']);
        $this->createTravelOrder(['departure_at' => '2027-04-21T10:00:00Z', 'return_at' => null]);

        $response = $this->listTravelPeriod(to: '2027-04-20T23:59:59Z');

        $this->assertEqualsCanonicalizing([$roundTrip['id'], $oneWay['id']], $response->json('data.*.id'));
    }

    public function test_filters_are_combined(): void
    {
        $match = $this->createTravelOrder(['destination_id' => self::SAO_PAULO, 'departure_at' => '2027-04-15T10:00:00Z', 'return_at' => null], self::OTHER_REQUESTER);
        $this->createTravelOrder(['destination_id' => self::RIO_DE_JANEIRO, 'departure_at' => '2027-04-15T10:00:00Z', 'return_at' => null], self::OTHER_REQUESTER);
        $this->createTravelOrder(['destination_id' => self::SAO_PAULO, 'departure_at' => '2027-05-15T10:00:00Z', 'return_at' => null], self::OTHER_REQUESTER);
        $this->createTravelOrder(['destination_id' => self::SAO_PAULO, 'departure_at' => '2027-04-15T10:00:00Z', 'return_at' => null]);
        $this->travelTo('2027-03-12 12:00:00');
        $this->createTravelOrder(['destination_id' => self::SAO_PAULO, 'departure_at' => '2027-04-15T10:00:00Z', 'return_at' => null], self::OTHER_REQUESTER);

        $response = $this->withToken($this->keycloak->administratorToken())->getJson('/api/v1/travel-orders?'.http_build_query([
            'status' => 'requested',
            'destination' => 'são paulo',
            'requester_id' => self::OTHER_REQUESTER['sub'],
            'created_from' => '2027-03-10T00:00:00Z',
            'created_to' => '2027-03-11T00:00:00Z',
            'travel_from' => '2027-04-01T00:00:00Z',
            'travel_to' => '2027-04-30T23:59:59Z',
        ]));

        $response->assertOk()
            ->assertJsonPath('data.*.id', [$match['id']])
            ->assertJsonPath('meta.total', 1);
    }

    public function test_empty_pagination_parameters_use_the_defaults(): void
    {
        $this->createTravelOrders(2);

        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?page=&per_page=&sort=');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 15, 'total' => 2, 'last_page' => 1]);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    #[DataProvider('invalidParameters')]
    public function test_invalid_parameter_is_rejected_with_the_error_of_the_field(string $query, array $errors): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?'.$query);

        $this->assertProblem($response, 422, 'Dados inválidos', 'Um ou mais campos são inválidos.', ['errors' => $errors]);
    }

    /**
     * @return iterable<string, array{string, array<string, list<string>>}>
     */
    public static function invalidParameters(): iterable
    {
        yield 'per_page acima do máximo' => ['per_page=101', ['per_page' => ['O campo itens por página não pode ser maior que 100.']]];
        yield 'per_page zero' => ['per_page=0', ['per_page' => ['O campo itens por página deve ser no mínimo 1.']]];
        yield 'per_page que não é número' => ['per_page=dez', ['per_page' => ['O campo itens por página deve ser um número inteiro.']]];
        yield 'page zero' => ['page=0', ['page' => ['O campo página deve ser no mínimo 1.']]];
        yield 'page fracionária' => ['page=1.5', ['page' => ['O campo página deve ser um número inteiro.']]];
        yield 'sort desconhecido' => ['sort=status', ['sort' => ['O valor informado em ordenação não é permitido.']]];
        yield 'sort decrescente pela Ida' => ['sort=-departure_at', ['sort' => ['O valor informado em ordenação não é permitido.']]];
        yield 'parâmetro repetido como lista' => ['page[]=1', ['page' => ['O campo página deve ser um número inteiro.']]];
        yield 'status fora do glossário' => ['status=pending', ['status' => ['O valor informado em status não é permitido.']]];
        yield 'status como lista' => ['status[]=requested', ['status' => ['O campo status deve ser um texto.']]];
        yield 'destination_id que não é número' => ['destination_id=sao-paulo', ['destination_id' => ['O campo Destino deve ser um número inteiro.']]];
        yield 'destination longo demais' => ['destination='.str_repeat('a', 101), ['destination' => ['O campo nome do Destino não pode ter mais de 100 caracteres.']]];
        yield 'requester_id como lista' => ['requester_id[]=x', ['requester_id' => ['O campo Solicitante deve ser um texto.']]];
        yield 'created_from sem fuso' => ['created_from=2027-03-10T10:00:00', ['created_from' => [self::iso8601Error('data inicial da criação')]]];
        yield 'created_to só com a data' => ['created_to=2027-03-10', ['created_to' => [self::iso8601Error('data final da criação')]]];
        yield 'travel_from com dia inexistente' => ['travel_from=2027-02-30T10:00:00Z', ['travel_from' => [self::iso8601Error('data inicial do período da viagem')]]];
        // Na query string, o + do fuso precisa ir codificado (%2B); sem isso ele chega como espaço.
        yield 'travel_to com + sem codificar' => ['travel_to=2027-04-10T10:00:00+01:00', ['travel_to' => [self::iso8601Error('data final do período da viagem')]]];
        yield 'created_to antes de created_from' => [
            'created_from=2027-03-10T12:00:00Z&created_to=2027-03-10T08:59:59-03:00',
            ['created_to' => ['A data final da criação não pode ser anterior à data inicial.']],
        ];
        yield 'travel_to antes de travel_from' => [
            'travel_from=2027-04-10T00:00:00Z&travel_to=2027-04-09T23:59:59Z',
            ['travel_to' => ['A data final do período da viagem não pode ser anterior à data inicial.']],
        ];
        yield 'data inicial inválida não acusa a final' => [
            'travel_from=amanha&travel_to=2027-04-09T23:59:59Z',
            ['travel_from' => [self::iso8601Error('data inicial do período da viagem')]],
        ];
        yield 'vários campos de uma vez' => ['status=pending&per_page=500', [
            'status' => ['O valor informado em status não é permitido.'],
            'per_page' => ['O campo itens por página não pode ser maior que 100.'],
        ]];
    }

    private static function iso8601Error(string $attribute): string
    {
        return "O campo {$attribute} deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.";
    }

    public function test_listing_travel_orders_requires_access_token(): void
    {
        $response = $this->getJson('/api/v1/travel-orders');

        $this->assertUnauthorized($response);
    }

    /**
     * O Administrador toma a Decisão pela API: aprova (`approved`) ou cancela (`cancelled`) o pedido.
     */
    private function decide(string $id, string $status): void
    {
        $action = ['approved' => 'approve', 'cancelled' => 'cancel'][$status];

        $this->withToken($this->keycloak->administratorToken())
            ->postJson("/api/v1/travel-orders/{$id}/{$action}")
            ->assertOk();

        $this->withoutToken();
    }

    /**
     * Lista, como o Solicitante padrão, os pedidos cuja viagem acontece na faixa informada.
     *
     * @return TestResponse<Response>
     */
    private function listTravelPeriod(?string $from = null, ?string $to = null): TestResponse
    {
        $query = http_build_query(array_filter(['travel_from' => $from, 'travel_to' => $to]));

        return $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/travel-orders?'.$query)->assertOk();
    }

    /**
     * Cria pedidos do Solicitante padrão, um por minuto, e devolve-os na ordem de criação.
     *
     * @return list<array<string, mixed>>
     */
    private function createTravelOrders(int $count): array
    {
        $created = [];

        for ($i = 0; $i < $count; $i++) {
            $this->travelTo(now()->addMinute());
            $created[] = $this->createTravelOrder();
        }

        return $created;
    }

    /**
     * Cria um Pedido de Viagem pela API e devolve o pedido da resposta.
     *
     * @param  array<string, mixed>  $data  campos que substituem os padrão
     * @param  array<string, mixed>|null  $requester  claims do Solicitante; nulo para o Solicitante padrão
     * @return array<string, mixed>
     */
    private function createTravelOrder(array $data = [], ?array $requester = null): array
    {
        return $this->createTravelOrderAs($this->keycloak->requesterToken($requester ?? []), $data);
    }

    /**
     * Cria um Pedido de Viagem com o token informado, cuja Pessoa passa a ser o Solicitante.
     *
     * @param  array<string, mixed>  $data  campos que substituem os padrão
     * @return array<string, mixed>
     */
    private function createTravelOrderAs(string $token, array $data = []): array
    {
        /** @var array<string, mixed> $travelOrder */
        $travelOrder = $this->withToken($token)
            ->postJson('/api/v1/travel-orders', [
                'destination_id' => self::SAO_PAULO,
                'departure_at' => '2027-03-15T09:30:00-03:00',
                'return_at' => '2027-03-20T18:00:00-03:00',
                ...$data,
            ])
            ->assertCreated()
            ->json('data');

        $this->withoutToken();

        return $travelOrder;
    }
}
