<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchDestinationsRequest;
use App\Http\Resources\DestinationResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;

/**
 * Busca de Destinos no Catálogo de Destinos pelo nome da cidade.
 */
class SearchDestinationsController
{
    private const MAX_RESULTS = 20;

    public function __invoke(SearchDestinationsRequest $request, DestinationCatalogQuery $catalog): AnonymousResourceCollection
    {
        return DestinationResource::collection($catalog->search($request->searchText(), self::MAX_RESULTS));
    }
}
