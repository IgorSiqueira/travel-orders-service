<?php

namespace TravelOrders\Infrastructure\Outbox;

use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Psr\Log\LoggerInterface;
use TravelOrders\Application\Clock;
use TravelOrders\Application\EventPublishing\DuplicateEventRejected;
use TravelOrders\Application\EventPublishing\EventMessage;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Application\EventPublishing\EventPublishingFailed;

/**
 * Relay do transactional outbox (ADR 0002): publica no broker os eventos pendentes da
 * tabela outbox_events, em lotes e na ordem em que foram gravados, e marca cada um como
 * publicado só depois da confirmação do broker.
 *
 * O lote fica travado (FOR UPDATE SKIP LOCKED) até o fim da passada, então dois relays ao
 * mesmo tempo não publicam o mesmo evento. Se o broker não confirmar um evento, ele continua
 * pendente, com mais uma tentativa contada, e a passada para ali, para os seguintes não
 * passarem à frente dele. Se a marcação se perder depois da confirmação (o relay cai no
 * meio), o evento sai de novo na próxima passada; a deduplicação do RabbitMQ recusa a
 * repetição pelo event_id e o evento é marcado como publicado.
 */
final readonly class OutboxRelay
{
    /** Routing key de cada tipo de evento na exchange topic travel-orders. */
    private const ROUTING_KEYS = [
        'TravelOrderApproved' => 'travel_order.approved',
        'TravelOrderCancelled' => 'travel_order.cancelled',
    ];

    public function __construct(
        private ConnectionInterface $connection,
        private EventPublisher $publisher,
        private Clock $clock,
        private LoggerInterface $logger,
        private int $batchSize = 100,
    ) {}

    public function relay(): RelayResult
    {
        // No REPEATABLE READ padrão do MySQL, o FOR UPDATE trava também o intervalo depois do último
        // pendente, onde entra o evento de toda Decisão nova: ela esperaria o relay (e o RabbitMQ).
        // No READ COMMITTED o lote trava só as próprias linhas. Vale para as próximas transações
        // desta conexão, que no processo do relay é só dele.
        $this->connection->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return $this->connection->transaction(function (): RelayResult {
            $pending = $this->connection->table('outbox_events')
                ->whereNull('published_at')
                ->orderBy('id')
                ->limit($this->batchSize)
                ->lock('FOR UPDATE SKIP LOCKED')
                ->get(['id', 'event_id', 'event_type', 'payload', 'attempts']);

            $published = 0;
            foreach ($pending as $event) {
                $context = ['event_id' => $event->event_id, 'event_type' => $event->event_type];

                try {
                    $this->publisher->publish($this->messageFor($event->event_id, $event->event_type, $event->payload));
                    $this->logger->info('Evento de Decisão publicado.', $context);
                } catch (DuplicateEventRejected $duplicate) {
                    $this->logger->warning('Evento de Decisão já estava no RabbitMQ; a repetição foi descartada.', [
                        ...$context,
                        'error' => $duplicate->getMessage(),
                    ]);
                } catch (EventPublishingFailed $failure) {
                    $this->outboxEvent($event->id)->increment('attempts');
                    $this->logger->warning('Evento de Decisão não publicado; continua pendente.', [
                        ...$context,
                        'attempts' => $event->attempts + 1,
                        'error' => $failure->getMessage(),
                    ]);

                    return new RelayResult($published, failed: true, morePending: true);
                }

                $this->outboxEvent($event->id)->update(['published_at' => $this->nowInUtc()]);
                $published++;
            }

            return new RelayResult($published, failed: false, morePending: $pending->count() === $this->batchSize);
        });
    }

    /**
     * @throws EventPublishingFailed para um tipo de evento sem routing key, que fica pendente como os que o broker não confirma
     */
    private function messageFor(string $eventId, string $eventType, string $payload): EventMessage
    {
        return new EventMessage(
            messageId: $eventId,
            deduplicationKey: $eventId,
            type: $eventType,
            routingKey: self::ROUTING_KEYS[$eventType] ?? throw new EventPublishingFailed(sprintf('Tipo de evento sem routing key: %s', $eventType)),
            body: $payload,
        );
    }

    private function outboxEvent(int $id): Builder
    {
        return $this->connection->table('outbox_events')->where('id', $id);
    }

    private function nowInUtc(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
