<?php

namespace TravelOrders\Application\TravelOrder;

use DateTimeImmutable;
use TravelOrders\Application\DestinationCatalog\DestinationView;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

/**
 * Um Pedido de Viagem no formato devolvido pelas consultas de leitura. Todas as datas em UTC.
 */
final readonly class TravelOrderView
{
    public function __construct(
        public string $id,
        public RequesterView $requester,
        public DestinationView $destination,
        public DateTimeImmutable $departureAt,
        public ?DateTimeImmutable $returnAt,
        public TravelOrderStatus $status,
        public ?DecisionView $decision,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
