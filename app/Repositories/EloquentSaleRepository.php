<?php

namespace App\Repositories;

use App\Contracts\Sales\SaleRepository;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

final class EloquentSaleRepository implements SaleRepository
{
    public function findActiveWarehouse(int $warehouseId): ?Warehouse
    {
        return Warehouse::query()
            ->whereKey($warehouseId)
            ->where('is_active', true)
            ->first();
    }

    public function findActiveCustomer(?int $customerId): ?Customer
    {
        if (!$customerId) {
            return null;
        }

        return Customer::query()
            ->whereKey($customerId)
            ->where('is_active', true)
            ->first();
    }

    public function findActiveProducts(array $productIds): Collection
    {
        return Product::query()
            ->whereIn('id', $productIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');
    }

    public function create(array $attributes): Sale
    {
        return Sale::query()->create($attributes);
    }

    public function createItems(Sale $sale, array $items): void
    {
        $sale->items()->createMany($items);
    }

    public function lockForUpdate(int $saleId): Sale
    {
        return Sale::query()
            ->with('items')
            ->lockForUpdate()
            ->findOrFail($saleId);
    }

    public function markPaid(Sale $sale): Sale
    {
        $sale->update(['status' => 'paid']);

        return $sale->fresh(['items']);
    }

    public function markCancelled(Sale $sale): Sale
    {
        $sale->update(['status' => 'cancelled']);

        return $sale->fresh(['items']);
    }
}
