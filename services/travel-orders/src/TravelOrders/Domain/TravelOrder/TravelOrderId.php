<?php

namespace TravelOrders\Domain\TravelOrder;

use InvalidArgumentException;

/**
 * Identificador público de um Pedido de Viagem: um UUID, para não ser possível adivinhar nem contar pedidos.
 */
final readonly class TravelOrderId
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private function __construct(public string $value) {}

    /**
     * @throws InvalidArgumentException quando o texto não é um UUID
     */
    public static function fromString(string $value): self
    {
        $value = strtolower($value);

        if (preg_match(self::UUID_PATTERN, $value) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" não é um identificador de Pedido de Viagem válido.', $value));
        }

        return new self($value);
    }
}
