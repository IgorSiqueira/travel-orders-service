<?php

namespace TravelOrders\Infrastructure\Keycloak;

use Closure;
use DateTimeInterface;
use Firebase\JWT\JWT;
use stdClass;
use Throwable;
use TravelOrders\Application\Identity\AccessTokenVerifier;
use TravelOrders\Application\Identity\IdentityProviderUnavailable;
use TravelOrders\Application\Identity\InvalidAccessToken;
use TravelOrders\Domain\Person;

/**
 * Valida o token de acesso emitido pelo Keycloak e diz quem é a pessoa autenticada.
 *
 * Aceita só tokens de acesso (`typ` Bearer) assinados em RS256 por uma chave do realm,
 * dentro da validade, emitidos pela URL pública do Keycloak (`iss`) e destinados a este
 * serviço (`aud`).
 */
final class KeycloakTokenVerifier implements AccessTokenVerifier
{
    /**
     * Tolerância para diferenças de relógio entre o Keycloak e a API.
     */
    private const LEEWAY_SECONDS = 5;

    /**
     * @param  Closure(): DateTimeInterface  $clock
     */
    public function __construct(
        private readonly RealmKeys $realmKeys,
        private readonly string $issuer,
        private readonly string $audience,
        private readonly string $administratorRole,
        private readonly Closure $clock,
    ) {}

    /**
     * @throws InvalidAccessToken
     * @throws IdentityProviderUnavailable
     */
    public function verify(string $token): Person
    {
        $keys = $this->realmKeys->signingKeys($this->keyId($token));

        // A biblioteca guarda a tolerância e o "agora" em estado estático: ajusta só durante a verificação.
        $previousLeeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY_SECONDS;
        JWT::$timestamp = ($this->clock)()->getTimestamp();

        try {
            $claims = JWT::decode($token, $keys);
        } catch (Throwable $exception) {
            throw new InvalidAccessToken('Token recusado: '.$exception->getMessage(), previous: $exception);
        } finally {
            JWT::$leeway = $previousLeeway;
            JWT::$timestamp = null;
        }

        $this->assertIsAccessTokenForThisService($claims);

        return $this->person($claims);
    }

    private function keyId(string $token): ?string
    {
        try {
            $header = JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $token)[0]));
        } catch (Throwable $exception) {
            throw new InvalidAccessToken('Cabeçalho do token ilegível', previous: $exception);
        }

        $kid = $header instanceof stdClass ? ($header->kid ?? null) : null;

        return is_string($kid) ? $kid : null;
    }

    private function assertIsAccessTokenForThisService(stdClass $claims): void
    {
        if (! isset($claims->exp)) {
            throw new InvalidAccessToken('Token sem expiração (exp)');
        }

        $issuer = $claims->iss ?? null;
        if ($issuer !== $this->issuer) {
            throw new InvalidAccessToken('Emissor (iss) inesperado: '.(is_string($issuer) ? $issuer : 'ausente').'; esperado: '.$this->issuer);
        }

        $audiences = $claims->aud ?? [];
        if (! in_array($this->audience, is_array($audiences) ? $audiences : [$audiences], true)) {
            throw new InvalidAccessToken("Audiência (aud) não inclui {$this->audience}");
        }

        if (($claims->typ ?? null) !== 'Bearer') {
            throw new InvalidAccessToken('Não é um token de acesso (typ diferente de Bearer)');
        }
    }

    private function person(stdClass $claims): Person
    {
        $roles = $claims->realm_access->roles ?? [];

        return new Person(
            id: $this->requiredString($claims, 'sub'),
            name: $this->requiredString($claims, 'name'),
            email: $this->requiredString($claims, 'email'),
            isAdministrator: is_array($roles) && in_array($this->administratorRole, $roles, true),
        );
    }

    private function requiredString(stdClass $claims, string $claim): string
    {
        $value = $claims->{$claim} ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidAccessToken("Token sem a claim {$claim}");
        }

        return $value;
    }
}
