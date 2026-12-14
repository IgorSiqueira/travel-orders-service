<?php

namespace TravelOrders\Domain\TravelOrder;

use DomainException;

/**
 * Tentativa de deixar um Pedido de Viagem num estado que as regras do domínio não permitem.
 */
abstract class TravelOrderRuleViolation extends DomainException {}
