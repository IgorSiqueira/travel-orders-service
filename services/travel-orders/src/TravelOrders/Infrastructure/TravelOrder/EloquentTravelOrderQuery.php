<?php

namespace TravelOrders\Infrastructure\TravelOrder;

use Illuminate\Database\Eloquent\Builder;
use TravelOrders\Application\TravelOrder\DecisionView;
use TravelOrders\Application\TravelOrder\RequesterView;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Application\TravelOrder\TravelOrderView;
use TravelOrders\Domain\Person;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

/**
 * Consulta de leitura dos Pedidos de Viagem sobre o model Eloquent.
 */
final readonly class EloquentTravelOrderQuery implements TravelOrderQuery
{
    public function findVisibleTo(TravelOrderId $id, Person $viewer): ?TravelOrderView
    {
        $model = $this->visibleTo($viewer)
            ->with('destination')
            ->where('uuid', $id->value)
            ->first();

        return $model === null ? null : $this->toView($model);
    }

    /**
     * Pedidos que a Pessoa pode ver: todos para o Administrador, só os próprios para o Solicitante.
     *
     * @return Builder<TravelOrderModel>
     */
    private function visibleTo(Person $viewer): Builder
    {
        return TravelOrderModel::query()
            ->unless($viewer->isAdministrator, fn (Builder $query) => $query->where('requester_id', $viewer->id));
    }

    private function toView(TravelOrderModel $model): TravelOrderView
    {
        return new TravelOrderView(
            id: $model->uuid,
            requester: new RequesterView($model->requester_id, $model->requester_name, $model->requester_email),
            destination: $model->destination->toView(),
            departureAt: $model->departure_at,
            returnAt: $model->return_at,
            status: TravelOrderStatus::from($model->status),
            decision: $model->decided_at === null ? null : new DecisionView(
                (string) $model->decided_by_id,
                (string) $model->decided_by_name,
                $model->decided_at,
            ),
            createdAt: $model->created_at,
            updatedAt: $model->updated_at,
        );
    }
}
