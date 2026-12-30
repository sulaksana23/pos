<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchPrice;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Illuminate\Support\Collection;

/**
 * Stok dan harga per cabang. `products.stock` adalah total semua cabang dan `branch_stocks` menyimpan bagian
 * cabang lain, sehingga cabang pertama selalu memegang sisanya.
 */
class StockService
{
    public function here(Product $product): int
    {
        return $this->at(Branch::currentId(), $product);
    }

    public function at(int $branchId, Product $product): int
    {
        $rows = BranchStock::query()->where('product_id', $product->id);

        return $branchId === Branch::MAIN
            ? (int) $product->stock - (int) $rows->sum('qty')
            : (int) $rows->where('branch_id', $branchId)->sum('qty');
    }

    /**
     * Ganti stok total dan harga bersama dengan milik cabang ini, hanya untuk ditampilkan atau dihitung.
     * Totalnya tetap ada di `stock_total`. Harga grosir hilang bila cabang ini sudah menjual lebih murah.
     * Jangan simpan model hasilnya.
     *
     * @template TKey of array-key
     *
     * @param  Collection<TKey, Product>  $products
     * @return Collection<TKey, Product>
     */
    public function localize(Collection $products): Collection
    {
        $branchId = Branch::currentId();
        $elsewhere = BranchStock::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->when($branchId !== Branch::MAIN, fn ($query) => $query->where('branch_id', $branchId))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty) as qty')
            ->pluck('qty', 'product_id');
        $prices = BranchPrice::query()
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('price', 'product_id');

        return $products->each(function (Product $product) use ($branchId, $elsewhere, $prices): void {
            $total = (int) $product->stock;
            $qty = (int) ($elsewhere[$product->id] ?? 0);

            $product->setAttribute('stock_total', $total);
            $product->setAttribute('stock', $branchId === Branch::MAIN ? $total - $qty : $qty);

            if (isset($prices[$product->id])) {
                $price = (int) $prices[$product->id];
                $product->setAttribute('price', $price);

                if ($product->wholesale_price !== null && $product->wholesale_price >= $price) {
                    $product->setAttribute('wholesale_price', null);
                }
            }
        });
    }

    /**
     * Produk aktif yang stoknya di cabang ini sudah mencapai batas minimum. Produk beresep tidak ikut,
     * karena yang dibeli adalah bahannya.
     *
     * @return Collection<int, Product>
     */
    public function low(): Collection
    {
        return $this->localize(Product::query()->where('is_active', true)->whereDoesntHave('recipeItems')->get())
            ->filter(fn (Product $product) => $product->isLowStock())
            ->sortBy('stock')
            ->values();
    }

    /**
     * Jumlah produk yang sedang dikirim antarcabang, yang tidak termasuk `products.stock`.
     */
    public function onTheWay(int $productId): int
    {
        return (int) StockTransferItem::query()
            ->where('product_id', $productId)
            ->whereIn('stock_transfer_id', StockTransfer::query()->onTheWay()->select('id'))
            ->sum('qty');
    }

    /**
     * Tambah (atau kurangi) stok di cabang ini.
     */
    public function change(int $productId, int $qty): void
    {
        Product::query()->whereKey($productId)->increment('stock', $qty);

        $this->shift(Branch::currentId(), $productId, $qty);
    }

    /**
     * Ubah bagian satu cabang tanpa mengubah total. Baris produknya harus sudah terkunci.
     */
    public function shift(int $branchId, int $productId, int $qty): void
    {
        if ($branchId === Branch::MAIN) {
            return;
        }

        BranchStock::query()
            ->firstOrCreate(['branch_id' => $branchId, 'product_id' => $productId], ['qty' => 0])
            ->increment('qty', $qty);
    }
}
