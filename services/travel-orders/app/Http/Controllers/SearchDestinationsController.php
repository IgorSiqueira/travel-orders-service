<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Application\DestinationCatalog\DestinationView;

/**
 * Busca de Destinos no Catálogo de Destinos pelo nome da cidade.
 */
class SearchDestinationsController
{
    private const MAX_RESULTS = 20;

    public function __invoke(Request $request, DestinationCatalogQuery $catalog): JsonResponse
    {
        /** @var array{q: string} $input */
        $input = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $destinations = $catalog->search($input['q'], self::MAX_RESULTS);

        return new JsonResponse(
            ['data' => array_map(fn (DestinationView $destination) => [
                'id' => $destination->id,
                'name' => $destination->name,
                'state' => $destination->state,
                'label' => $destination->label(),
            ], $destinations)],
            options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
