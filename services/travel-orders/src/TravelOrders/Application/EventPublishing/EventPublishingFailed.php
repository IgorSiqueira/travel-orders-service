<?php

namespace TravelOrders\Application\EventPublishing;

use RuntimeException;

/**
 * O broker não confirmou a mensagem: ela pode ou não ter chegado, então o evento continua
 * pendente para ser publicado de novo (a deduplicação descarta a repetição).
 */
final class EventPublishingFailed extends RuntimeException {}
