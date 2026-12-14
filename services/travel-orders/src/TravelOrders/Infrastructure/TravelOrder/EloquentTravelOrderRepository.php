<?php

namespace TravelOrders\Infrastructure\TravelOrder;

use Illuminate\Support\Str;
use TravelOrders\Domain\TravelOrder\Administrator;
use TravelOrders\Domain\TravelOrder\Decision;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\Requester;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrder;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

/**
 * Repositório de Pedidos de Viagem sobre o model Eloquent, com mapeamento explícito entre o
 * model e o agregado nos dois sentidos.
 */
final readonly class EloquentTravelOrderRepository implements TravelOrderRepository
{
    public function nextIdentity(): TravelOrderId
    {
        return TravelOrderId::fromString((string) Str::uuid());
    }

    public function save(TravelOrder $travelOrder): void
    {
        $model = TravelOrderModel::query()->where('uuid', $travelOrder->id()->value)->first() ?? new TravelOrderModel;

        $model->forceFill([
            'uuid' => $travelOrder->id()->value,
            'requester_id' => $travelOrder->requester()->id,
            'requester_name' => $travelOrder->requester()->name,
            'requester_email' => $travelOrder->requester()->email,
            'destination_id' => $travelOrder->destination()->code,
            'departure_at' => $travelOrder->departure()->value,
            'return_at' => $travelOrder->return()?->value,
            'status' => $travelOrder->status()->value,
            'decided_by_id' => $travelOrder->decision()?->decidedBy->id,
            'decided_by_name' => $travelOrder->decision()?->decidedBy->name,
            'decided_at' => $travelOrder->decision()?->decidedAt,
        ])->save();
    }

    /**
     * Trava a linha do pedido (FOR UPDATE) até o fim da transação em curso, para dois comandos
     * simultâneos sobre o mesmo pedido não decidirem os dois a partir de Solicitado.
     */
    public function find(TravelOrderId $id): ?TravelOrder
    {
        $model = TravelOrderModel::query()->where('uuid', $id->value)->lockForUpdate()->first();

        return $model === null ? null : TravelOrder::reconstitute(
            TravelOrderId::fromString($model->uuid),
            new Requester($model->requester_id, $model->requester_name, $model->requester_email),
            new DestinationId($model->destination_id),
            DepartureTime::fromDateTime($model->departure_at),
            $model->return_at === null ? null : ReturnTime::fromDateTime($model->return_at),
            TravelOrderStatus::from($model->status),
            $model->decided_at === null ? null : new Decision(
                Administrator::reconstitute((string) $model->decided_by_id, (string) $model->decided_by_name),
                $model->decided_at,
            ),
        );
    }
}
