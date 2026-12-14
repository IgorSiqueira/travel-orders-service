<?php

namespace TravelOrders\Application\EventPublishing;

use RuntimeException;

/**
 * O broker recusou a mensagem por já ter uma com a mesma chave de deduplicação: o evento já
 * foi entregue antes (a marcação como publicado é que se perdeu), então não há o que reenviar.
 */
final class DuplicateEventRejected extends RuntimeException {}
