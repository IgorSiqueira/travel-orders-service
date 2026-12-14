<?php

namespace TravelOrders\Application\TravelOrder;

use DateTimeImmutable;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

/**
 * Filtros da listagem de Pedidos de Viagem. Filtro nulo não restringe nada; os informados se somam.
 *
 * Os filtros só restringem o que a Pessoa já pode ver: nunca ampliam a visibilidade. Os limites
 * das faixas de datas entram na faixa.
 */
final readonly class TravelOrderFilters
{
    /**
     * @param  int|null  $destinationId  código IBGE do Destino
     * @param  string|null  $destinationName  parte do nome do Destino, sem diferenciar acentos e maiúsculas
     * @param  string|null  $requesterId  identificador (`sub`) do Solicitante
     * @param  DateTimeImmutable|null  $travelFrom  data inicial do período da viagem: um pedido com Volta entra se a
     *                                              Volta não for antes dele; um pedido só de ida, se a Ida não for
     * @param  DateTimeImmutable|null  $travelTo  data final do período da viagem: o pedido entra se a Ida não for depois dele
     */
    public function __construct(
        public ?TravelOrderStatus $status = null,
        public ?int $destinationId = null,
        public ?string $destinationName = null,
        public ?string $requesterId = null,
        public ?DateTimeImmutable $createdFrom = null,
        public ?DateTimeImmutable $createdTo = null,
        public ?DateTimeImmutable $travelFrom = null,
        public ?DateTimeImmutable $travelTo = null,
    ) {}
}
