<?php

namespace TravelOrders\Infrastructure\Keycloak;

use RuntimeException;

/**
 * Não foi possível obter as chaves públicas do realm (Keycloak fora do ar ou subindo).
 */
final class KeycloakUnavailable extends RuntimeException {}
