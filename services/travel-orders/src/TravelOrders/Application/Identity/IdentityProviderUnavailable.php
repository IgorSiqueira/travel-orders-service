<?php

namespace TravelOrders\Application\Identity;

use RuntimeException;

/**
 * Não é possível verificar tokens agora, porque o provedor de identidade está fora do ar ou subindo.
 */
final class IdentityProviderUnavailable extends RuntimeException {}
