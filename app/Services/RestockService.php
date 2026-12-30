<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\RecipeItem;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Support\StoreClock;
use Illuminate\Support\Collection;

/**
 * Usulan belanja untuk produk yang stoknya menipis di cabang ini.
 */
class RestockService
{
    /**
     * Berapa hari penjualan yang harus cukup, dan rentang hari untuk membaca kecepatan jualnya.
     */
    private const COVER_DAYS = 14;

    private const PACE_DAYS = 30;

    public function __construct(private readonly StockService $stock) {}

    /**
     * Cukup sampai dua kali stok minimum atau dua minggu penjualan, mana yang lebih banyak.
     *
     * @return Collection<int, array{product_id: int, qty: int, cost: int}>
     */
    public function suggestions(): Collection
    {
        $since = StoreClock::startOf(StoreClock::today()->subDays(self::PACE_DAYS - 1));
        $sold = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->where('transactions.created_at', '>=', $since)
            ->groupBy('transaction_items.product_id')
            ->selectRaw('transaction_items.product_id, SUM(transaction_items.qty * transaction_items.unit_qty) as total')
            ->toBase()
            ->pluck('total', 'product_id');

        // Produk beresep menghabiskan bahannya, dan bahan itulah yang dibeli.
        foreach (RecipeItem::query()->whereIn('product_id', $sold->keys())->get() as $item) {
            $sold[$item->ingredient_id] = (int) ($sold[$item->ingredient_id] ?? 0) + (int) $sold[$item->product_id] * $item->qty;
        }

        return $this->stock->low()->sortBy('name')->values()->toBase()->map(function (Product $product) use ($sold): array {
            $pace = (int) ($sold[$product->id] ?? 0);
            $target = max($product->stock_alert * 2, (int) ceil($pace * self::COVER_DAYS / self::PACE_DAYS));

            return [
                'product_id' => $product->id,
                'qty' => max(1, $target - (int) $product->stock),
                'cost' => (int) $product->cost,
            ];
        });
    }
}
