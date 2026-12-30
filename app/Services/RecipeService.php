<?php

namespace App\Services;

use App\Models\Product;
use App\Models\RecipeItem;
use Illuminate\Support\Collection;

/**
 * Produk yang dibuat dari bahan baku: stok dan modalnya mengikuti bahan-bahannya.
 */
class RecipeService
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * Resep produk-produk ini beserta bahannya; produk tanpa resep tidak ikut.
     *
     * @param  iterable<int, int>  $productIds
     * @return Collection<int, Collection<int, RecipeItem>>
     */
    public function of(iterable $productIds): Collection
    {
        return RecipeItem::query()
            ->whereIn('product_id', collect($productIds)->all())
            ->with('ingredient')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy('product_id');
    }

    /**
     * Ubah stok sebanyak `$qty` biji, lewat bahannya bila produk ini punya resep.
     */
    public function change(int $productId, int $qty): void
    {
        $recipe = RecipeItem::query()->where('product_id', $productId)->orderBy('ingredient_id')->get();

        if ($recipe->isEmpty()) {
            $this->stock->change($productId, $qty);

            return;
        }

        foreach ($recipe as $item) {
            $this->stock->change($item->ingredient_id, $qty * $item->qty);
        }
    }

    /**
     * Modal satu biji: jumlah harga bahannya, atau harga beli produk bila tanpa resep.
     *
     * @param  Collection<int, Collection<int, RecipeItem>>  $recipes
     */
    public function unitCost(Product $product, Collection $recipes): int
    {
        $recipe = $recipes->get($product->id);

        return $recipe === null
            ? (int) $product->cost
            : (int) $recipe->sum(fn (RecipeItem $item) => $item->ingredient->cost * $item->qty);
    }

    /**
     * Ganti stok produk beresep dengan jumlah porsi yang masih bisa dibuat dari bahan di cabang ini.
     * Hanya untuk ditampilkan atau dihitung; panggil setelah `localize` dan jangan simpan modelnya.
     *
     * @template TKey of array-key
     *
     * @param  Collection<TKey, Product>  $products
     * @return Collection<TKey, Product>
     */
    public function portions(Collection $products): Collection
    {
        $recipes = $this->of($products->pluck('id'));
        $ingredients = $this->stock->localize(
            Product::query()->whereIn('id', $recipes->flatten()->pluck('ingredient_id')->unique())->get()->keyBy('id')
        );

        return $products->each(function (Product $product) use ($recipes, $ingredients): void {
            $recipe = $recipes->get($product->id);
            $product->setAttribute('has_recipe', $recipe !== null);

            if ($recipe !== null) {
                $portions = (int) $recipe->min(
                    fn (RecipeItem $item) => intdiv(max(0, (int) $ingredients[$item->ingredient_id]->stock), max(1, $item->qty))
                );
                $product->setAttribute('stock', $portions);
                $product->setAttribute('stock_total', $portions);
            }
        });
    }
}
