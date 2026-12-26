<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok satu produk yang kedaluwarsa pada tanggal yang sama.
 */
class ProductBatch extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'product_id',
        'purchase_id',
        'expires_at',
        'qty',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'date',
            'qty' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
