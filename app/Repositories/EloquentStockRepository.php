<?php

namespace App\Repositories;

use App\Contracts\Inventory\StockRepository;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Collection;

final class EloquentStockRepository implements StockRepository
{
    public function lockBalances(int $productId, array $warehouseIds): Collection
    {
        $warehouseIds = array_values(array_unique(array_map('intval', $warehouseIds)));
        sort($warehouseIds);

        $now = now();
        Stock::query()->insertOrIgnore(
            array_map(
                fn (int $warehouseId): array => [
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'quantity' => 0,
                    'reserved_qty' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $warehouseIds,
            ),
        );

        return Stock::query()
            ->where('product_id', $productId)
            ->whereIn('warehouse_id', $warehouseIds)
            ->orderBy('warehouse_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('warehouse_id');
    }

    public function createMovement(array $attributes): StockMovement
    {
        return StockMovement::query()->create($attributes);
    }
}
