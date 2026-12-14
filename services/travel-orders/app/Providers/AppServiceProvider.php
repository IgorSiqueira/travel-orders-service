<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use TravelOrders\Application\Clock;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Application\Outbox;
use TravelOrders\Application\Transaction;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;
use TravelOrders\Infrastructure\Clock\SystemClock;
use TravelOrders\Infrastructure\DestinationCatalog\EloquentDestinationCatalogQuery;
use TravelOrders\Infrastructure\Outbox\DatabaseOutbox;
use TravelOrders\Infrastructure\Persistence\DatabaseTransaction;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
