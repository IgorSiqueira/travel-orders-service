<?php

namespace Tests\Feature;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DecisionEventContract;
use Tests\Support\FakeEventPublisher;
use Tests\TestCase;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Infrastructure\Outbox\OutboxRelay;

/**
 * O relay convivendo com outras conexões ao MySQL: dois relays ao mesmo tempo não publicam o
 * mesmo evento, e uma Decisão grava o evento dela sem esperar o lote que o relay está
 * publicando. Precisa de dados gravados de verdade (sem a transação do RefreshDatabase), para
 * uma segunda conexão ao MySQL enxergá-los.
 */
class ConcurrentOutboxRelaysTest extends TestCase
{
    use DatabaseTruncation;
    use DecisionEventContract;

    /** @var list<string> */
    protected $tablesToTruncate = ['outbox_events'];

    private FakeEventPublisher $rabbitMq;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rabbitMq = new FakeEventPublisher;
        $this->app->instance(EventPublisher::class, $this->rabbitMq);
    }

    protected function tearDown(): void
    {
        // Os dados deste teste ficam gravados: não podem sobrar para os testes seguintes.
        DB::table('outbox_events')->truncate();

        parent::tearDown();
    }

    public function test_relay_skips_events_locked_by_another_relay_instead_of_waiting_for_them(): void
    {
        $lockedEventId = $this->recordPendingEvent();
        $freeEventId = $this->recordPendingEvent();
        $otherRelay = $this->otherConnection();
        $otherRelay->beginTransaction();
        $otherRelay->table('outbox_events')->where('event_id', $lockedEventId)->lockForUpdate()->sole();
        // Sem o SKIP LOCKED, o relay esperaria a trava e o teste falharia em 1 segundo em vez de 50.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $result = $this->app->make(OutboxRelay::class)->relay();
        } finally {
            $otherRelay->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }

        $this->assertSame(1, $result->published);
        $this->assertSame([$freeEventId], array_map(fn ($message) => $message->messageId, $this->rabbitMq->published));
        $this->assertNull(DB::table('outbox_events')->where('event_id', $lockedEventId)->value('published_at'));
    }

    public function test_a_decision_records_its_event_while_the_relay_is_publishing_a_batch(): void
    {
        $this->recordPendingEvent();
        $decision = $this->otherConnection();
        // A Decisão não pode esperar o relay (nem o RabbitMQ): se esperar, falha em 1 segundo.
        $decision->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $recordedDuringPublishing = null;
        $this->rabbitMq->whilePublishing(function () use ($decision, &$recordedDuringPublishing): void {
            $recordedDuringPublishing ??= $this->recordPendingEvent($decision);
        });

        $this->app->make(OutboxRelay::class)->relay();

        $this->assertNotNull($recordedDuringPublishing);
        $this->assertNull(DB::table('outbox_events')->where('event_id', $recordedDuringPublishing)->value('published_at'));
    }

    /**
     * Grava um evento pendente no outbox, com o primeiro exemplo do contrato como conteúdo.
     */
    private function recordPendingEvent(?ConnectionInterface $connection = null): string
    {
        $event = $this->decisionEventSchema()->examples[0];
        $event->event_id = (string) Str::uuid();

        ($connection ?? DB::connection())->table('outbox_events')->insert([
            'event_id' => $event->event_id,
            'event_type' => $event->event_type,
            'payload' => json_encode($event, JSON_THROW_ON_ERROR),
            'occurred_at' => '2027-03-11 08:15:00',
        ]);

        return $event->event_id;
    }

    private function otherConnection(): ConnectionInterface
    {
        config(['database.connections.other_relay' => config('database.connections.mysql')]);

        return DB::connection('other_relay');
    }
}
