<?php

namespace TravelOrders\Domain\TravelOrder;

use DateTimeImmutable;

/**
 * A Volta: data e hora de retorno da viagem.
 */
final readonly class ReturnTime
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
