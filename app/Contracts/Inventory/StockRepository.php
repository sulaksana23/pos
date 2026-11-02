<?php

namespace App\Contracts\Inventory;

use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Collection;

interface StockRepository
{
    /**
     * Create missing stock rows, then lock both warehouse balances in a stable order.
     *
     * @param array<int> $warehouseIds
     * @return Collection<int, Stock> keyed by warehouse ID
     */
    public function lockBalances(int $productId, array $warehouseIds): Collection;

    public function createMovement(array $attributes): StockMovement;
}
