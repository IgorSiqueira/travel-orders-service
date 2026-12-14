<?php

namespace App\Auth;

use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use TravelOrders\Application\Identity\AccessTokenVerifier;
use TravelOrders\Application\Identity\IdentityProviderUnavailable;
use TravelOrders\Application\Identity\InvalidAccessToken;

/**
 * Guard do Laravel que autentica pelo token de acesso (Bearer) do cabeçalho Authorization.
 *
 * Quem valida o token é o {@see AccessTokenVerifier}; o concreto (Keycloak) é escolhido no
 * IdentityServiceProvider.
 *
 * Diferente do RequestGuard do framework, esquece a pessoa quando a requisição muda, para
 * que cada requisição seja autenticada pelo próprio token mesmo quando várias passam pelo
 * mesmo processo (como nos testes).
 */
final class AccessTokenGuard implements Guard
{
    use GuardHelpers;

    public function __construct(
        private readonly AccessTokenVerifier $verifier,
        private Request $request,
    ) {}

    /**
     * @throws IdentityProviderUnavailable quando o token não pode ser verificado agora
     */
    public function user(): ?AuthenticatedUser
    {
        if ($this->user instanceof AuthenticatedUser) {
            return $this->user;
        }

        $token = $this->request->bearerToken();

        if ($token === null || $token === '') {
            return null;
        }

        try {
            return $this->user = new AuthenticatedUser($this->verifier->verify($token));
        } catch (InvalidAccessToken $exception) {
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
