<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $product_id
 * @property int $expected
 * @property int $counted
 * @property Product $product
 */
class StockCountItem extends Model
{
    protected $fillable = ['stock_count_id', 'product_id', 'expected', 'counted'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'expected' => 'integer', 'counted' => 'integer'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function difference(): int
    {
        return $this->counted - $this->expected;
    }
}
