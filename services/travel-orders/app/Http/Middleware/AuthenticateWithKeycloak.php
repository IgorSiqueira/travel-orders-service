<?php

namespace App\Http\Middleware;

use App\Http\ProblemDetails;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use TravelOrders\Domain\Person;
use TravelOrders\Infrastructure\Keycloak\InvalidToken;
use TravelOrders\Infrastructure\Keycloak\KeycloakTokenVerifier;
use TravelOrders\Infrastructure\Keycloak\KeycloakUnavailable;

/**
 * Exige um token de acesso do Keycloak válido em toda rota da API versionada e
 * deixa a pessoa autenticada disponível para injeção como {@see Person}.
 */
final class AuthenticateWithKeycloak
{
    public function __construct(private readonly KeycloakTokenVerifier $verifier) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            throw new AuthenticationException;
        }

        try {
            $person = $this->verifier->verify($token);
        } catch (InvalidToken $exception) {
            Log::notice($exception->getMessage());

            throw new AuthenticationException;
        } catch (KeycloakUnavailable $exception) {
            Log::error('Não foi possível obter as chaves públicas do Keycloak.', ['exception' => $exception]);

            return ProblemDetails::response(503, 'O serviço de autenticação está temporariamente indisponível.');
        }

        $request->attributes->set(Person::class, $person);

        return $next($request);
    }
}
