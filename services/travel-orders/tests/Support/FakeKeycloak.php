<?php

namespace Tests\Support;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Faz o papel do Keycloak nos testes: assina tokens com pares de chaves locais e
 * responde ao JWKS do realm pelo Http::fake, sem nenhum Keycloak no ar.
 */
final class FakeKeycloak
{
    /**
     * Pares de chaves gerados uma vez por processo, porque gerar RSA é lento.
     *
     * @var array<string, OpenSSLAsymmetricKey>
     */
    private static array $keyPairs = [];

    /**
     * Identificadores (kid) das chaves publicadas no JWKS.
     *
     * @var list<string>
     */
    private array $publishedKids = ['chave-1'];

    private bool $available = true;

    public static function fake(): self
    {
        $keycloak = new self;

        Http::preventStrayRequests();
        Http::fake([
            $keycloak->jwksUrl() => fn () => $keycloak->available
                ? Http::response($keycloak->jwks())
                : Http::response('Keycloak fora do ar', 503),
        ]);

        return $keycloak;
    }

    public function issuer(): string
    {
        return rtrim((string) config('keycloak.public_url'), '/').'/realms/'.config('keycloak.realm');
    }

    public function jwksUrl(): string
    {
        return rtrim((string) config('keycloak.internal_url'), '/').'/realms/'.config('keycloak.realm').'/protocol/openid-connect/certs';
    }

    /**
     * Token de acesso de um Solicitante, com claims no formato do Keycloak.
     *
     * @param  array<string, mixed>  $claims  claims que substituem as padrão; valor null remove a claim
     */
    public function requesterToken(array $claims = [], string $kid = 'chave-1'): string
    {
        return $this->token([
            'sub' => 'a1b2c3d4-0000-4000-8000-000000000001',
            'name' => 'Bruno Costa',
            'email' => 'bruno.costa@example.com',
            'realm_access' => ['roles' => ['default-roles-travel-orders', 'offline_access']],
            ...$claims,
        ], $kid);
    }

    /**
     * Token de acesso de um Administrador (papel de realm travel-admin).
     */
    public function administratorToken(): string
    {
        return $this->token([
            'sub' => 'a1b2c3d4-0000-4000-8000-0000000000ad',
            'name' => 'Ana Lima',
            'email' => 'ana.lima@example.com',
            'realm_access' => ['roles' => ['default-roles-travel-orders', 'travel-admin']],
        ]);
    }

    /**
     * Claims de um token de acesso do realm válido agora, sem os dados da pessoa.
     *
     * @return array<string, mixed>
     */
    public function accessTokenClaims(): array
    {
        $now = now()->getTimestamp();

        return [
            'exp' => $now + 300,
            'iat' => $now,
            'jti' => (string) Str::uuid(),
            'iss' => $this->issuer(),
            'aud' => ['travel-orders-api', 'account'],
            'typ' => 'Bearer',
            'azp' => 'travel-orders-api',
        ];
    }

    /**
     * Assina em RS256 um token com a chave privada do kid informado.
     *
     * @param  array<string, mixed>  $claims  claims que substituem as padrão; valor null remove a claim
     */
    public function token(array $claims, string $kid = 'chave-1'): string
    {
        $payload = array_filter([...$this->accessTokenClaims(), ...$claims], fn (mixed $value) => $value !== null);

        return JWT::encode($payload, self::keyPair($kid), 'RS256', $kid);
    }

    /**
     * Passa a publicar uma nova chave no JWKS, como numa rotação de chaves do Keycloak.
     */
    public function rotateTo(string $kid): void
    {
        $this->publishedKids[] = $kid;
    }

    public function goOffline(): void
    {
        $this->available = false;
    }

    public function jwksRequestCount(): int
    {
        return Http::recorded(fn (Request $request) => $request->url() === $this->jwksUrl())->count();
    }

    public static function publicKeyPem(string $kid): string
    {
        return self::publicKeyDetails($kid)['key'];
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    private function jwks(): array
    {
        $keys = [
            // O Keycloak também publica uma chave de cifragem, que não serve para verificar assinaturas.
            ['kid' => 'chave-cifragem', 'kty' => 'RSA', 'alg' => 'RSA-OAEP', 'use' => 'enc', ...self::modulusAndExponent('chave-cifragem')],
        ];

        foreach ($this->publishedKids as $kid) {
            $keys[] = ['kid' => $kid, 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', ...self::modulusAndExponent($kid)];
        }

        return ['keys' => $keys];
    }

    /**
     * @return array{n: string, e: string}
     */
    private static function modulusAndExponent(string $kid): array
    {
        $details = self::publicKeyDetails($kid);

        return [
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ];
    }

    /**
     * @return array{key: string, rsa: array{n: string, e: string}}
     */
    private static function publicKeyDetails(string $kid): array
    {
        /** @var array{key: string, rsa: array{n: string, e: string}}|false $details chave RSA: o OpenSSL sempre devolve esses campos */
        $details = openssl_pkey_get_details(self::keyPair($kid));

        return $details === false ? throw new RuntimeException('Chave inválida') : $details;
    }

    private static function keyPair(string $kid): OpenSSLAsymmetricKey
    {
        return self::$keyPairs[$kid] ??= openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]) ?: throw new RuntimeException('Não foi possível gerar o par de chaves de teste');
    }
}
