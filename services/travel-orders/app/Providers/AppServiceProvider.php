<?php

namespace App\Providers;

use App\Auth\KeycloakGuard;
use App\Auth\KeycloakUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Domain\Person;
use TravelOrders\Infrastructure\DestinationCatalog\EloquentDestinationCatalogQuery;
use TravelOrders\Infrastructure\Keycloak\KeycloakTokenVerifier;
use TravelOrders\Infrastructure\Keycloak\RealmKeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DestinationCatalogQuery::class, EloquentDestinationCatalogQuery::class);

        $this->app->singleton(RealmKeys::class, fn (Application $app) => new RealmKeys(
            $app->make(HttpClient::class),
            $app->make(Cache::class),
            $this->realmUrl('keycloak.internal_url').'/protocol/openid-connect/certs',
            (int) config('keycloak.jwks_cache_ttl'),
        ));

        $this->app->singleton(KeycloakTokenVerifier::class, fn (Application $app) => new KeycloakTokenVerifier(
            $app->make(RealmKeys::class),
            issuer: $this->realmUrl('keycloak.public_url'),
            audience: $this->stringConfig('keycloak.audience'),
            administratorRole: $this->stringConfig('keycloak.administrator_role'),
            clock: fn () => Date::now(),
        ));

        // A pessoa autenticada pelo guard "api" na requisição atual, para injeção nos controllers.
        $this->app->bind(Person::class, function (Application $app): Person {
            $user = $app->make(AuthFactory::class)->guard('api')->user();

            return $user instanceof KeycloakUser ? $user->person : throw new AuthenticationException;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::extend('keycloak', function (Application $app): KeycloakGuard {
            $guard = new KeycloakGuard($app->make(KeycloakTokenVerifier::class), $app->make(Request::class));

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
