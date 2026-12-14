<?php

namespace TravelOrders\Application;

/**
 * Executa uma operação de forma atômica: ou tudo o que ela gravou fica, ou nada fica.
 */
interface Transaction
{
    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public function run(callable $operation): mixed;
}
