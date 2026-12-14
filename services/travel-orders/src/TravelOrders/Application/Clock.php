<?php

namespace TravelOrders\Application;

use DateTimeImmutable;

/**
 * O relógio de onde os casos de uso tiram o horário atual que entregam ao agregado.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
