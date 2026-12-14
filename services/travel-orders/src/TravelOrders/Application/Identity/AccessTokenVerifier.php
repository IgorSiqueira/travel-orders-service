<?php

namespace TravelOrders\Application\Identity;

use TravelOrders\Domain\Person;

/**
 * Valida o token de acesso emitido pelo provedor de identidade e diz quem é a pessoa autenticada.
 */
interface AccessTokenVerifier
{
    /**
     * @throws InvalidAccessToken quando o token não pode ser aceito
     * @throws IdentityProviderUnavailable quando não é possível verificar o token agora
     */
    public function verify(string $token): Person;
}
