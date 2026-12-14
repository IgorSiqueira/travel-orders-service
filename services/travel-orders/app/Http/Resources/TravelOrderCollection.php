<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Uma página de Pedidos de Viagem, com os links de navegação e os metadados da paginação.
 */
class TravelOrderCollection extends ResourceCollection
{
    public $collects = TravelOrderResource::class;

    /**
     * Troca os metadados padrão do Laravel (pensados para links de HTML) por um formato enxuto.
     *
     * @param  array<string, mixed>  $paginated
     * @param  array{links: array<string, string|null>, meta: array<string, mixed>}  $default
     * @return array<string, mixed>
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'links' => $default['links'],
            'meta' => [
                'current_page' => $paginated['current_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'last_page' => $paginated['last_page'],
            ],
        ];
    }

    public function jsonOptions(): int
    {
        return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    }
}
