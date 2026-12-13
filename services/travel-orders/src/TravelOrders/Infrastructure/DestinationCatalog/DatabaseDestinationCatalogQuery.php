<?php

namespace TravelOrders\Infrastructure\DestinationCatalog;

use Illuminate\Database\ConnectionInterface;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Application\DestinationCatalog\DestinationView;

/**
 * Busca no Catálogo de Destinos apoiada na collation insensível a acento e maiúscula da tabela.
 *
 * Os curingas do LIKE (`%` e `_`) digitados na busca são tratados como texto comum.
 */
final readonly class DatabaseDestinationCatalogQuery implements DestinationCatalogQuery
{
    public function __construct(private ConnectionInterface $database) {}

    public function search(string $text, int $limit): array
    {
        $escapedText = addcslashes($text, '\\%_');

        $rows = $this->database->table('destinations')
            ->select(['id', 'name', 'state'])
            ->where('name', 'like', '%'.$escapedText.'%')
            // Cidades cujo nome começa com o texto aparecem antes das que só o contêm.
            ->orderByRaw('name like ? desc', [$escapedText.'%'])
            ->orderBy('name')
            ->orderBy('state')
            ->limit($limit)
            ->get();

        $destinations = [];

        foreach ($rows as $row) {
            $destinations[] = new DestinationView((int) $row->id, (string) $row->name, (string) $row->state);
        }

        return $destinations;
    }
}
