<?php

namespace TravelOrders\Application\DestinationCatalog;

/**
 * Consulta de leitura do Catálogo de Destinos.
 */
interface DestinationCatalogQuery
{
    /**
     * Busca os Destinos cujo nome contém o texto, ignorando acentos e maiúsculas.
     *
     * @param  positive-int  $limit
     * @return list<DestinationView>
     */
    public function search(string $text, int $limit): array;
}
