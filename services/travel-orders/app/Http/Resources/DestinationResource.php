<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use TravelOrders\Application\DestinationCatalog\DestinationView;

/**
 * Um Destino do Catálogo de Destinos no formato da API.
 *
 * @property DestinationView $resource
 */
class DestinationResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, state: string, label: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'state' => $this->resource->state,
            'label' => $this->resource->label(),
        ];
    }

    public function jsonOptions(): int
    {
        return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    }
}
