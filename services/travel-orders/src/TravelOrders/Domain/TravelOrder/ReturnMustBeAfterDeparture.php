<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * A Volta informada não é posterior à Ida.
 */
final class ReturnMustBeAfterDeparture extends TravelOrderRuleViolation
{
    public function __construct()
    {
        parent::__construct('A Volta deve ser posterior à Ida.');
    }
}
