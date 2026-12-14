<?php

namespace TravelOrders\Application\Identity;

use RuntimeException;

/**
 * O token de acesso não pode ser aceito. A mensagem diz o motivo, para os logs.
 */
final class InvalidAccessToken extends RuntimeException {}
