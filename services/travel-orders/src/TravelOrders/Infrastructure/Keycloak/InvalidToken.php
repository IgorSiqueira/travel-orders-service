<?php

namespace TravelOrders\Infrastructure\Keycloak;

use RuntimeException;

/**
 * O token de acesso não pode ser aceito. A mensagem diz o motivo, para os logs.
 */
final class InvalidToken extends RuntimeException {}
