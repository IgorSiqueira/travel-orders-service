<?php

namespace TravelOrders\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use TravelOrders\Application\Transaction;

/**
 * Transação no banco do serviço: desfaz tudo se a operação lançar uma exceção.
 */
final readonly class DatabaseTransaction implements Transaction
{
    public function __construct(private ConnectionInterface $connection) {}

    public function run(callable $operation): mixed
    {
        return $this->connection->transaction(fn () => $operation());
    }
}
