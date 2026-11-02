<?php

namespace App\Contracts\Sales;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

interface SaleRepository
{
    public function findActiveWarehouse(int $warehouseId): ?Warehouse;

    public function findActiveCustomer(?int $customerId): ?Customer;

    /**
     * @param array<int> $productIds
     * @return Collection<int, \App\Models\Product> keyed by product ID
     */
    public function findActiveProducts(array $productIds): Collection;

    public function create(array $attributes): Sale;

    public function createItems(Sale $sale, array $items): void;

    public function lockForUpdate(int $saleId): Sale;

    public function markPaid(Sale $sale): Sale;

    public function markCancelled(Sale $sale): Sale;
}
