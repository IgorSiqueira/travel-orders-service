<?php

namespace TravelOrders\Infrastructure\DestinationCatalog;

use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;

/**
 * Consulta de leitura do Catálogo de Destinos sobre o model Eloquent.
 */
final readonly class EloquentDestinationCatalogQuery implements DestinationCatalogQuery
{
    public function search(string $text, int $limit): array
    {
        $destinations = DestinationModel::query()
            ->searchByName($text)
            ->limit($limit)
            ->get()
            ->map(fn (DestinationModel $destination) => $destination->toView())
            ->all();

        return array_values($destinations);
    }
}
