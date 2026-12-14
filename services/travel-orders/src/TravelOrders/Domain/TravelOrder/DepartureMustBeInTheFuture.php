<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * A Ida informada não está no futuro.
 */
final class DepartureMustBeInTheFuture extends TravelOrderRuleViolation
{
    public function __construct()
    {
        parent::__construct('A Ida deve ser no futuro.');
    }
}
