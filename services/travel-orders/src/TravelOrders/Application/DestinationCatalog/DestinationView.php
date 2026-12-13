<?php

namespace TravelOrders\Application\DestinationCatalog;

/**
 * Um Destino do Catálogo de Destinos, no formato devolvido pelas consultas de leitura.
 */
final readonly class DestinationView
{
    public function __construct(
        public int $id,
        public string $name,
        public string $state,
    ) {}

    /**
     * Rótulo que distingue cidades homônimas, como "São Paulo - SP".
     */
    public function label(): string
    {
        return sprintf('%s - %s', $this->name, $this->state);
    }
}
