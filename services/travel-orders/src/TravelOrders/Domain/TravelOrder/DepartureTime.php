<?php

namespace TravelOrders\Domain\TravelOrder;

use DateTimeImmutable;

/**
 * A Ida: data e hora de partida da viagem.
 */
final readonly class DepartureTime
{
    private function __construct(public DateTimeImmutable $value) {}

    /**
     * Guarda o instante em UTC e em segundos inteiros, como ele é persistido e devolvido pela API.
     */
    public static function fromDateTime(DateTimeImmutable $value): self
    {
        return new self(new DateTimeImmutable('@'.$value->getTimestamp()));
    }
}
