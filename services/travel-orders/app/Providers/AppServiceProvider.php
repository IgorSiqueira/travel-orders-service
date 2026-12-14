<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use TravelOrders\Application\Clock;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Application\Outbox;
use TravelOrders\Application\Transaction;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;
use TravelOrders\Infrastructure\Clock\SystemClock;
use TravelOrders\Infrastructure\DestinationCatalog\EloquentDestinationCatalogQuery;
use TravelOrders\Infrastructure\Outbox\DatabaseOutbox;
use TravelOrders\Infrastructure\Outbox\OutboxRelay;
use TravelOrders\Infrastructure\Persistence\DatabaseTransaction;
use TravelOrders\Infrastructure\RabbitMq\AmqpEventPublisher;
use TravelOrders\Infrastructure\TravelOrder\EloquentTravelOrderQuery;
use TravelOrders\Infrastructure\TravelOrder\EloquentTravelOrderRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Clock::class, SystemClock::class);
        $this->app->bind(DestinationCatalogQuery::class, EloquentDestinationCatalogQuery::class);
        $this->app->bind(TravelOrderQuery::class, EloquentTravelOrderQuery::class);
        $this->app->bind(TravelOrderRepository::class, EloquentTravelOrderRepository::class);
        $this->app->bind(Transaction::class, DatabaseTransaction::class);
        $this->app->bind(Outbox::class, DatabaseOutbox::class);

        // Relay do outbox (comando outbox:relay): um publicador só, que mantém a conexão aberta entre as publicações.
        $this->app->singleton(EventPublisher::class, fn () => AmqpEventPublisher::fromUrl(
            (string) config('rabbitmq.url'),
            (string) config('rabbitmq.user'),
            (string) config('rabbitmq.password'),
            (string) config('rabbitmq.exchange'),
            (float) config('rabbitmq.confirm_timeout_seconds'),
        ));
        $this->app->when(OutboxRelay::class)->needs('$batchSize')->giveConfig('outbox.batch_size');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Em produção o HTTPS termina no túnel da Cloudflare e a API recebe HTTP (ADR 0005), sem
        // cabeçalho confiável que diga o esquema original: os links que ela devolve (Location e
        // paginação) partem da URL pública configurada em APP_URL, não da requisição.
        if ($this->app->isProduction()) {
            $publicUrl = rtrim((string) config('app.url'), '/');
            URL::forceRootUrl($publicUrl);

            $scheme = parse_url($publicUrl, PHP_URL_SCHEME);
            if (is_string($scheme)) {
                URL::forceScheme($scheme);
            }
        }
    }
}
