<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bahan yang dipakai satu porsi produk, mis. 18 gram kopi, dalam satuan bahannya.
 *
 * @property int $product_id
 * @property int $ingredient_id
 * @property int $qty
 * @property Product $ingredient
 */
class RecipeItem extends Model
{
    protected $fillable = ['product_id', 'ingredient_id', 'qty'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'ingredient_id' => 'integer', 'qty' => 'integer'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'ingredient_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
