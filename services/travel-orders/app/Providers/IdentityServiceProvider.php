<?php

namespace App\Providers;

use App\Auth\AccessTokenGuard;
use App\Auth\GuardCurrentPerson;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use TravelOrders\Application\Identity\AccessTokenVerifier;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Infrastructure\Keycloak\KeycloakTokenVerifier;
use TravelOrders\Infrastructure\Keycloak\RealmKeys;

/**
 * Identidade delegada ao Keycloak (ADR 0001): liga as interfaces de identidade da aplicação
 * às implementações concretas e registra o guard que autentica as rotas de /api/v1.
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RealmKeys::class, fn (Application $app) => new RealmKeys(
            $app->make(HttpClient::class),
            $app->make(Cache::class),
            $this->realmUrl('keycloak.internal_url').'/protocol/openid-connect/certs',
            (int) config('keycloak.jwks_cache_ttl'),
        ));

        $this->app->singleton(AccessTokenVerifier::class, fn (Application $app) => new KeycloakTokenVerifier(
            $app->make(RealmKeys::class),
            issuer: $this->realmUrl('keycloak.public_url'),
            audience: $this->stringConfig('keycloak.audience'),
            administratorRole: $this->stringConfig('keycloak.administrator_role'),
            clock: fn () => Date::now(),
        ));

        $this->app->bind(CurrentPerson::class, GuardCurrentPerson::class);
    }

    public function boot(): void
    {
        Auth::extend('access-token', function (Application $app): AccessTokenGuard {
            $guard = new AccessTokenGuard($app->make(AccessTokenVerifier::class), $app->make(Request::class));

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });
    }

    private function stringConfig(string $key): string
    {
        return (string) config($key);
    }

    /**
     * URL do realm a partir da URL base do Keycloak guardada na configuração informada.
     */
    private function realmUrl(string $baseUrlKey): string
    {
        return rtrim($this->stringConfig($baseUrlKey), '/').'/realms/'.$this->stringConfig('keycloak.realm');
    }
}
