<?php

namespace TravelOrders\Domain\TravelOrder;

use DomainException;

/**
 * A Pessoa não pode tomar a Decisão sobre o Pedido de Viagem.
 */
abstract class DecisionNotAllowed extends DomainException {}
