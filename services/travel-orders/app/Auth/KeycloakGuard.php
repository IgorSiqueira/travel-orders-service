<?php

namespace App\Auth;

use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use TravelOrders\Infrastructure\Keycloak\InvalidToken;
use TravelOrders\Infrastructure\Keycloak\KeycloakTokenVerifier;
use TravelOrders\Infrastructure\Keycloak\KeycloakUnavailable;

/**
 * Guard do Laravel que autentica pelo token de acesso do Keycloak no cabeçalho Authorization.
 *
 * Diferente do RequestGuard do framework, esquece a pessoa quando a requisição muda, para
 * que cada requisição seja autenticada pelo próprio token mesmo quando várias passam pelo
 * mesmo processo (como nos testes).
 */
final class KeycloakGuard implements Guard
{
    use GuardHelpers;

    public function __construct(
        private readonly KeycloakTokenVerifier $verifier,
        private Request $request,
    ) {}

    /**
     * @throws KeycloakUnavailable quando as chaves públicas do realm não podem ser obtidas
     */
    public function user(): ?KeycloakUser
    {
        if ($this->user instanceof KeycloakUser) {
            return $this->user;
        }

        $token = $this->request->bearerToken();

        if ($token === null || $token === '') {
            return null;
        }

        try {
            return $this->user = new KeycloakUser($this->verifier->verify($token));
        } catch (InvalidToken $exception) {
            Log::notice($exception->getMessage());

            return null;
        }
    }

    /**
     * Não há login por credenciais no serviço: a identidade vem só do token.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return false;
    }

    public function setRequest(Request $request): self
    {
        $this->request = $request;
        $this->user = null;

        return $this;
    }
}
