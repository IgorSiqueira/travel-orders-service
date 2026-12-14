<?php

namespace TravelOrders\Infrastructure\Outbox;

/**
 * O que uma passada do relay pelo outbox conseguiu.
 */
final readonly class RelayResult
{
    public function __construct(
        /** Eventos marcados como publicados nesta passada: confirmados pelo broker ou recusados por ele como repetição. */
        public int $published,
        /** Um evento não foi publicado (o broker não confirmou, ou o relay não sabe publicar o tipo dele) e continua pendente: vale esperar antes de tentar de novo. */
        public bool $failed,
        /** Pode haver mais eventos pendentes: o lote veio cheio ou parou numa falha. */
        public bool $morePending,
    ) {}
}
