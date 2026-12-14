<?php

namespace TravelOrders\Infrastructure\Clock;

use DateTimeImmutable;
use Illuminate\Support\Facades\Date;
use TravelOrders\Application\Clock;

/**
 * O relógio do Laravel: nos testes, segue o horário fixado por travelTo/freezeTime.
 */
final readonly class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return Date::now()->toDateTimeImmutable();
    }
}
