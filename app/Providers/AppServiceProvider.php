<?php

namespace App\Providers;

use App\Contracts\Inventory\StockRepository;
use App\Contracts\Purchases\PurchaseRepository;
use App\Contracts\Sales\SaleRepository;
use App\Repositories\EloquentSaleRepository;
use App\Repositories\EloquentPurchaseRepository;
use App\Repositories\EloquentStockRepository;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Observers\PurchaseItemObserver;
use App\Observers\PurchaseObserver;
use App\Observers\SaleItemObserver;
use App\Observers\SaleObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StockRepository::class, EloquentStockRepository::class);
        $this->app->bind(SaleRepository::class, EloquentSaleRepository::class);
        $this->app->bind(PurchaseRepository::class, EloquentPurchaseRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sale::observe(SaleObserver::class);
        SaleItem::observe(SaleItemObserver::class);
        Purchase::observe(PurchaseObserver::class);
        PurchaseItem::observe(PurchaseItemObserver::class);
    }
}
