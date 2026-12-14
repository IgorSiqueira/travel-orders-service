<?php

namespace TravelOrders\Infrastructure\Outbox;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use LogicException;
use TravelOrders\Application\Outbox;
use TravelOrders\Domain\TravelOrder\TravelOrderApproved;
use TravelOrders\Domain\TravelOrder\TravelOrderCancelled;
use TravelOrders\Domain\TravelOrder\TravelOrderDecided;
use TravelOrders\Infrastructure\DestinationCatalog\DestinationModel;

/**
 * Outbox na tabela outbox_events do banco do serviço.
 *
 * Grava o envelope do evento já no formato do contrato (contracts/events/travel-order-decision.v1.schema.json),
 * pronto para o relay publicar como corpo da mensagem, com o event_id como chave de deduplicação.
 */
final readonly class DatabaseOutbox implements Outbox
{
    public const SCHEMA_VERSION = 1;

    public function __construct(private ConnectionInterface $connection) {}

    public function record(TravelOrderDecided $event): void
    {
        $eventId = (string) Str::uuid();
        $eventType = self::eventType($event);

        $this->connection->table('outbox_events')->insert([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => json_encode(
                $this->envelope($eventId, $eventType, $event),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
            'occurred_at' => self::utc($event->decision->decidedAt)->format('Y-m-d H:i:s'),
            'published_at' => null,
            'attempts' => 0,
        ]);
    }

    private static function eventType(TravelOrderDecided $event): string
    {
        return match (true) {
            $event instanceof TravelOrderApproved => 'TravelOrderApproved',
            $event instanceof TravelOrderCancelled => 'TravelOrderCancelled',
            default => throw new LogicException(sprintf('Evento sem tipo no contrato: %s', $event::class)),
        };
    }

    /**
     * Tudo o que a Notificação precisa, para o serviço de Notificações nunca consultar Pedidos de Viagem.
     *
     * @return array<string, mixed>
     */
    private function envelope(string $eventId, string $eventType, TravelOrderDecided $event): array
    {
        $destination = DestinationModel::query()->findOrFail($event->destination->code);

        return [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'schema_version' => self::SCHEMA_VERSION,
            'occurred_at' => self::iso8601($event->decision->decidedAt),
            'data' => [
                'travel_order' => [
                    'id' => $event->travelOrderId->value,
                    'destination' => [
                        'id' => $destination->id,
                        'name' => $destination->name,
                        'state' => $destination->state,
                    ],
                    'departure_at' => self::iso8601($event->departure->value),
                    'return_at' => $event->return === null ? null : self::iso8601($event->return->value),
                    'status' => $event->status()->value,
                ],
                'requester' => [
                    'id' => $event->requester->id,
                    'name' => $event->requester->name,
                    'email' => $event->requester->email,
                ],
                'decision' => [
                    'decided_by' => [
                        'id' => $event->decision->decidedBy->id,
                        'name' => $event->decision->decidedBy->name,
                    ],
                    'decided_at' => self::iso8601($event->decision->decidedAt),
                ],
            ],
        ];
    }

    private static function iso8601(DateTimeImmutable $dateTime): string
    {
        return self::utc($dateTime)->format('Y-m-d\TH:i:s\Z');
    }

    private static function utc(DateTimeImmutable $dateTime): DateTimeImmutable
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'));
    }
}
