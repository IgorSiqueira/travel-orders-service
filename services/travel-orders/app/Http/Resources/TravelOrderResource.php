<?php

namespace App\Http\Resources;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use TravelOrders\Application\TravelOrder\TravelOrderView;

/**
 * Um Pedido de Viagem no formato da API, com as datas em ISO 8601 e UTC.
 *
 * @property TravelOrderView $resource
 */
class TravelOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $order = $this->resource;

        return [
            'id' => $order->id,
            'requester' => [
                'id' => $order->requester->id,
                'name' => $order->requester->name,
                'email' => $order->requester->email,
            ],
            'destination' => [
                'id' => $order->destination->id,
                'name' => $order->destination->name,
                'state' => $order->destination->state,
            ],
            'departure_at' => self::utc($order->departureAt),
            'return_at' => $order->returnAt === null ? null : self::utc($order->returnAt),
            'status' => $order->status->value,
            'decision' => $order->decision === null ? null : [
                'decided_by' => [
                    'id' => $order->decision->decidedById,
                    'name' => $order->decision->decidedByName,
                ],
                'decided_at' => self::utc($order->decision->decidedAt),
            ],
            'created_at' => self::utc($order->createdAt),
            'updated_at' => self::utc($order->updatedAt),
        ];
    }

    public function jsonOptions(): int
    {
        return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    }

    private static function utc(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
