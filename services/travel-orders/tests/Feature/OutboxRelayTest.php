<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTravelOrders;
use Tests\Support\DecisionEventContract;
use Tests\Support\FakeEventPublisher;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;
use TravelOrders\Application\EventPublishing\EventMessage;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Infrastructure\Outbox\OutboxRelay;
use TravelOrders\Infrastructure\Outbox\RelayResult;

/**
 * Relay do outbox (ADR 0002): eventos de Decisão pendentes num MySQL real e um publicador
 * falso no lugar do RabbitMQ.
 */
class OutboxRelayTest extends TestCase
{
    use CreatesTravelOrders;
    use DecisionEventContract;
    use RefreshDatabase;

    private FakeEventPublisher $rabbitMq;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DestinationCatalogSeeder::class);

        $this->travelTo('2027-03-10 12:00:00');
        $this->keycloak = FakeKeycloak::fake();

        $this->rabbitMq = new FakeEventPublisher;
        $this->app->instance(EventPublisher::class, $this->rabbitMq);
    }

    /**
     * @return iterable<string, array{'approve'|'cancel', string, string}>
     */
    public static function decisions(): iterable
    {
        yield 'aprovação' => ['approve', 'TravelOrderApproved', 'travel_order.approved'];
        yield 'cancelamento' => ['cancel', 'TravelOrderCancelled', 'travel_order.cancelled'];
    }

    /**
     * @param  'approve'|'cancel'  $decision
     */
    #[DataProvider('decisions')]
    public function test_publishes_pending_decision_event_with_the_event_id_as_message_id_and_deduplication_key(string $decision, string $eventType, string $routingKey): void
    {
        $travelOrder = $this->createTravelOrderAsRequester();
        $this->decide($travelOrder['id'], $decision);

        $result = $this->relay();

        $this->assertSame(1, $result->published);
        $this->assertCount(1, $this->rabbitMq->published);
        $message = $this->rabbitMq->published[0];
        $event = $this->eventIn($message);
        $this->assertSame($travelOrder['id'], $event['data']['travel_order']['id']);
        $this->assertSame($eventType, $event['event_type']);
        $this->assertSame($event['event_id'], $message->messageId);
        $this->assertSame($event['event_id'], $message->deduplicationKey);
        $this->assertSame($eventType, $message->type);
        $this->assertSame($routingKey, $message->routingKey);
        $this->assertFollowsDecisionEventSchema($message->body);
    }

    public function test_does_not_publish_again_an_event_already_published(): void
    {
        $this->decide($this->createTravelOrderAsRequester()['id'], 'approve');
        $this->relay();

        $result = $this->relay();

        $this->assertSame(0, $result->published);
        $this->assertCount(1, $this->rabbitMq->published);
    }

    public function test_marks_as_published_an_event_the_broker_rejects_as_a_duplicate_of_one_it_already_has(): void
    {
        $travelOrder = $this->createTravelOrderAsRequester();
        $this->decide($travelOrder['id'], 'approve');
        $this->relay();
        // O relay caiu depois da confirmação e antes de marcar o evento: ele volta a ficar pendente.
        DB::table('outbox_events')->update(['published_at' => null]);

        $result = $this->relay();
        $afterwards = $this->relay();

        $this->assertFalse($result->failed);
        $this->assertSame(0, $afterwards->published);
        $this->assertCount(1, $this->rabbitMq->published);
        $this->assertSame(['published_at' => '2027-03-10 12:00:00', 'attempts' => 0], $this->outboxStateOf($travelOrder['id']));
    }

    public function test_keeps_the_event_pending_while_the_broker_does_not_confirm_and_publishes_it_when_it_comes_back(): void
    {
        $travelOrder = $this->createTravelOrderAsRequester();
        $this->decide($travelOrder['id'], 'approve');
        $this->rabbitMq->goDown();

        $failed = $this->relay();
        $failedAgain = $this->relay();

        $this->assertTrue($failed->failed);
        $this->assertTrue($failedAgain->failed);
        $this->assertSame(0, $failed->published);
        $this->assertSame(['published_at' => null, 'attempts' => 2], $this->outboxStateOf($travelOrder['id']));

        $this->rabbitMq->comeBack();
        $result = $this->relay();

        $this->assertFalse($result->failed);
        $this->assertSame(1, $result->published);
        $this->assertSame($travelOrder['id'], $this->eventIn($this->rabbitMq->published[0])['data']['travel_order']['id']);
    }

    public function test_marks_as_published_only_the_events_confirmed_before_the_broker_went_down(): void
    {
        $first = $this->createTravelOrderAsRequester();
        $second = $this->createTravelOrderAsRequester();
        $third = $this->createTravelOrderAsRequester();
        $this->decide($first['id'], 'approve');
        $this->decide($second['id'], 'cancel');
        $this->decide($third['id'], 'approve');
        $this->rabbitMq->failAfter(1);

        $result = $this->relay();

        $this->assertTrue($result->failed);
        $this->assertSame(1, $result->published);
        $this->assertNotNull($this->outboxStateOf($first['id'])['published_at']);
        $this->assertSame(['published_at' => null, 'attempts' => 1], $this->outboxStateOf($second['id']));
        $this->assertSame(['published_at' => null, 'attempts' => 0], $this->outboxStateOf($third['id']));

        $this->rabbitMq->comeBack();
        $this->relay();

        $this->assertSame(
            [$first['id'], $second['id'], $third['id']],
            array_map(fn (EventMessage $message) => $this->eventIn($message)['data']['travel_order']['id'], $this->rabbitMq->published),
        );
    }

    public function test_publishes_pending_events_in_batches_in_the_order_they_were_recorded(): void
    {
        $travelOrderIds = [];
        foreach (['approve', 'cancel', 'approve'] as $decision) {
            $travelOrderIds[] = $id = $this->createTravelOrderAsRequester()['id'];
            $this->decide($id, $decision);
        }

        $firstBatch = $this->relay(batchSize: 2);
        $secondBatch = $this->relay(batchSize: 2);

        $this->assertSame([2, true], [$firstBatch->published, $firstBatch->morePending]);
        $this->assertSame([1, false], [$secondBatch->published, $secondBatch->morePending]);
        $this->assertSame(
            $travelOrderIds,
            array_map(fn (EventMessage $message) => $this->eventIn($message)['data']['travel_order']['id'], $this->rabbitMq->published),
        );
    }

    public function test_relay_command_waits_longer_after_each_failure_until_the_broker_comes_back(): void
    {
        $travelOrder = $this->createTravelOrderAsRequester();
        $this->decide($travelOrder['id'], 'approve');
        $this->rabbitMq->goDownFor(attempts: 7);
        config(['outbox.max_retry_delay_seconds' => 30]);
        Sleep::fake();

        $this->assertSame(Command::SUCCESS, Artisan::call('outbox:relay', ['--stop-when-empty' => true]));

        Sleep::assertSequence([
            Sleep::for(1)->second(),
            Sleep::for(2)->seconds(),
            Sleep::for(4)->seconds(),
            Sleep::for(8)->seconds(),
            Sleep::for(16)->seconds(),
            Sleep::for(30)->seconds(),
            Sleep::for(30)->seconds(),
        ]);
        $this->assertCount(1, $this->rabbitMq->published);
        $this->assertSame($travelOrder['id'], $this->eventIn($this->rabbitMq->published[0])['data']['travel_order']['id']);
        $this->assertSame(['published_at' => '2027-03-10 12:00:00', 'attempts' => 7], $this->outboxStateOf($travelOrder['id']));
    }

    private function relay(int $batchSize = 100): RelayResult
    {
        return $this->app->make(OutboxRelay::class, ['batchSize' => $batchSize])->relay();
    }

    /**
     * @return array<string, mixed>
     */
    private function eventIn(EventMessage $message): array
    {
        /** @var array<string, mixed> $event */
        $event = json_decode($message->body, true, flags: JSON_THROW_ON_ERROR);

        return $event;
    }

    /**
     * Estado do evento de Decisão do pedido no outbox.
     *
     * @return array{published_at: ?string, attempts: int}
     */
    private function outboxStateOf(string $travelOrderId): array
    {
        $row = DB::table('outbox_events')
            ->where('payload->data->travel_order->id', $travelOrderId)
            ->sole(['published_at', 'attempts']);

        return ['published_at' => $row->published_at, 'attempts' => (int) $row->attempts];
    }
}
