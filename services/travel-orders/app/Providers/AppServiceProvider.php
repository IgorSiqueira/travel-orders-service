<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use TravelOrders\Application\DestinationCatalog\DestinationCatalogQuery;
use TravelOrders\Infrastructure\DestinationCatalog\DatabaseDestinationCatalogQuery;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DestinationCatalogQuery::class, DatabaseDestinationCatalogQuery::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
