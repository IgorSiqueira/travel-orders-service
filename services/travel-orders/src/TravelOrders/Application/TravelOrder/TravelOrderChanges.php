<?php

namespace TravelOrders\Application\TravelOrder;

use DateTimeImmutable;

/**
 * O que o Solicitante pediu para mudar num Pedido de Viagem; o que não foi informado fica como está.
 */
final readonly class TravelOrderChanges
{
    /**
     * @param  int|null  $destinationId  novo Destino (código IBGE); nulo mantém o atual
     * @param  DateTimeImmutable|null  $departure  nova Ida; nula mantém a atual
     * @param  bool  $returnInformed  se a Volta foi informada; sem ela a Volta atual fica como está
     * @param  DateTimeImmutable|null  $return  nova Volta quando informada; nula remove a Volta
     */
    public function __construct(
        public ?int $destinationId,
        public ?DateTimeImmutable $departure,
        public bool $returnInformed,
        public ?DateTimeImmutable $return,
    ) {}
}
