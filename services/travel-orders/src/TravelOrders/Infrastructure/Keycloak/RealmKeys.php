<?php

namespace TravelOrders\Infrastructure\Keycloak;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\Facades\Log;
use Throwable;
use TravelOrders\Application\Identity\IdentityProviderUnavailable;

/**
 * Chaves públicas de assinatura do realm, lidas do JWKS do Keycloak e mantidas em cache.
 *
 * Quando chega um token assinado por uma chave que ainda não está no cache (rotação de
 * chaves no Keycloak), o JWKS é buscado de novo, no máximo uma vez a cada
 * {@see self::REFRESH_INTERVAL_SECONDS}, para que tokens com `kid` inventado não
 * transformem cada requisição numa chamada ao Keycloak.
 */
final class RealmKeys
{
    private const CACHE_KEY = 'keycloak:jwks';

    private const REFRESH_LOCK_KEY = 'keycloak:jwks:refreshed-recently';

    private const REFRESH_INTERVAL_SECONDS = 30;

    public function __construct(
        private readonly HttpClient $http,
        private readonly Cache $cache,
        private readonly string $jwksUrl,
        private readonly int $cacheTtlSeconds,
    ) {}

    /**
     * Chaves RS256 de assinatura, indexadas pelo `kid`.
     *
     * @param  string|null  $kid  `kid` do token a verificar; se não estiver entre as chaves em cache, o JWKS é buscado de novo
     * @return array<string, Key>
     *
     * @throws IdentityProviderUnavailable
     */
    public function signingKeys(?string $kid): array
    {
        $jwks = $this->cache->get(self::CACHE_KEY);

        if (! is_array($jwks)) {
            return $this->refresh();
        }

        $keys = $this->parse($jwks);

        if ($kid === null || isset($keys[$kid]) || ! $this->cache->add(self::REFRESH_LOCK_KEY, true, self::REFRESH_INTERVAL_SECONDS)) {
            return $keys;
        }

        try {
            return $this->refresh();
        } catch (IdentityProviderUnavailable $exception) {
            // As chaves em cache continuam valendo: o token com `kid` desconhecido será recusado (401).
            Log::warning('Não foi possível recarregar as chaves públicas do Keycloak; seguem as do cache.', ['exception' => $exception]);

            return $keys;
        }
    }

    /**
     * Busca o JWKS no Keycloak e guarda em cache, se tiver chaves de assinatura utilizáveis.
     *
     * @return array<string, Key>
     */
    private function refresh(): array
    {
        try {
            $response = $this->http->acceptJson()->connectTimeout(2)->timeout(5)->get($this->jwksUrl);
        } catch (ConnectionException $exception) {
            throw new IdentityProviderUnavailable("Falha ao conectar ao JWKS em {$this->jwksUrl}", previous: $exception);
        }

        $jwks = $response->json();

        if (! $response->successful() || ! is_array($jwks)) {
            throw new IdentityProviderUnavailable("JWKS em {$this->jwksUrl} respondeu HTTP {$response->status()}");
        }

        // Interpreta antes de guardar, para não manter em cache uma resposta inútil.
        $keys = $this->parse($jwks);
        $this->cache->put(self::CACHE_KEY, $jwks, $this->cacheTtlSeconds);

        return $keys;
    }

    /**
     * Mantém só as chaves RSA de assinatura: o Keycloak também publica uma chave de cifragem.
     *
     * @param  array<mixed>  $jwks
     * @return array<string, Key>
     */
    private function parse(array $jwks): array
    {
        $keys = array_values(array_filter(
            is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [],
            fn (mixed $key) => is_array($key)
                && ($key['kty'] ?? null) === 'RSA'
                && ($key['use'] ?? 'sig') === 'sig'
                && ($key['alg'] ?? 'RS256') === 'RS256',
        ));

        try {
            return JWK::parseKeySet(['keys' => $keys], 'RS256');
        } catch (Throwable $exception) {
            throw new IdentityProviderUnavailable("JWKS em {$this->jwksUrl} não tem chaves RS256 válidas", previous: $exception);
        }
    }
}
