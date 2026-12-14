<?php

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

class TravelOrderIdTest extends TestCase
{
    public function test_travel_order_id_is_a_uuid_in_lowercase(): void
    {
        $id = TravelOrderId::fromString('5F0C6B1E-8D2A-4C3B-9E7F-1A2B3C4D5E6F');

        $this->assertSame('5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f', $id->value);
    }

    public function test_text_that_is_not_a_uuid_is_rejected_as_travel_order_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TravelOrderId::fromString('pedido-123');
    }
}
