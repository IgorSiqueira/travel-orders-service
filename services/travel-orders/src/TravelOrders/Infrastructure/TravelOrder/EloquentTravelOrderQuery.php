<?php

namespace TravelOrders\Infrastructure\TravelOrder;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use TravelOrders\Application\TravelOrder\DecisionView;
use TravelOrders\Application\TravelOrder\RequesterView;
use TravelOrders\Application\TravelOrder\TravelOrderFilters;
use TravelOrders\Application\TravelOrder\TravelOrderPage;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Application\TravelOrder\TravelOrderSort;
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

    public function listVisibleTo(Person $viewer, TravelOrderFilters $filters, TravelOrderSort $sort, int $page, int $perPage): TravelOrderPage
    {
        $query = $this->visibleTo($viewer)->with('destination');
        $this->applyFilters($query, $filters);
        $this->applySort($query, $sort);

        $paginator = $query->paginate(perPage: $perPage, page: $page);

        return new TravelOrderPage(
            array_values(array_map($this->toView(...), $paginator->items())),
            $paginator->total(),
            $page,
            $perPage,
        );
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

    /**
     * Comparações com null explícitas: filtros como `destination_id=0` também restringem.
     *
     * @param  Builder<TravelOrderModel>  $query
     */
    private function applyFilters(Builder $query, TravelOrderFilters $filters): void
    {
        if ($filters->status !== null) {
            $query->where('status', $filters->status->value);
        }

        if ($filters->destinationId !== null) {
            $query->where('destination_id', $filters->destinationId);
        }

        if ($filters->destinationName !== null) {
            $name = $filters->destinationName;
            $query->whereHas('destination', fn (Builder $destinations) => $destinations->nameContains($name));
        }

        if ($filters->requesterId !== null) {
            $query->where('requester_id', $filters->requesterId);
        }

        if ($filters->createdFrom !== null) {
            $query->where('created_at', '>=', self::utcRangeStart($filters->createdFrom));
        }

        if ($filters->createdTo !== null) {
            $query->where('created_at', '<=', self::utcRangeEnd($filters->createdTo));
        }

        // Período da viagem: a viagem não pode terminar (na Volta ou, sem Volta, na Ida) antes da data inicial da faixa...
        if ($filters->travelFrom !== null) {
            $from = self::utcRangeStart($filters->travelFrom);
            $query->where(fn (Builder $query) => $query->where('return_at', '>=', $from)
                ->orWhere(fn (Builder $query) => $query->whereNull('return_at')->where('departure_at', '>=', $from)));
        }

        // ...nem começar depois da data final dela.
        if ($filters->travelTo !== null) {
            $query->where('departure_at', '<=', self::utcRangeEnd($filters->travelTo));
        }
    }

    /**
     * A chave interna desempata pedidos com a mesma data, para a paginação não repetir nem pular pedidos.
     *
     * @param  Builder<TravelOrderModel>  $query
     */
    private function applySort(Builder $query, TravelOrderSort $sort): void
    {
        match ($sort) {
            TravelOrderSort::CreatedAt => $query->orderByDesc('created_at')->orderByDesc('id'),
            TravelOrderSort::DepartureAt => $query->orderBy('departure_at')->orderBy('id'),
        };
    }

    /**
     * Data inicial de uma faixa no formato das colunas: as datas são guardadas em UTC, em DATETIME
     * sem fuso nem fração de segundo. Uma fração arredonda para o segundo seguinte, porque o próprio
     * segundo da data inicial já fica antes dela.
     */
    private static function utcRangeStart(DateTimeImmutable $start): string
    {
        $utc = $start->setTimezone(new DateTimeZone('UTC'));

        return ($utc->format('u') === '000000' ? $utc : $utc->modify('+1 second'))->format('Y-m-d H:i:s');
    }

    /**
     * Data final de uma faixa no formato das colunas: cortar a fração de segundo não muda o resultado,
     * porque nenhuma data guardada fica entre o segundo cortado e a data final.
     */
    private static function utcRangeEnd(DateTimeImmutable $end): string
    {
        return $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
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
