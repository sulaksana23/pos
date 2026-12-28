<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    use BelongsToBranch;

    public const REASONS = [
        'stock_opname' => 'Stok opname',
        'restock' => 'Barang masuk / restock',
        'purchase' => 'Pembelian dari supplier',
        'supplier_return' => 'Retur ke supplier',
        'damaged' => 'Rusak',
        'expired' => 'Kedaluwarsa',
        'lost' => 'Hilang',
        'return' => 'Retur pelanggan',
        'import' => 'Impor massal',
        'transfer' => 'Kirim antarcabang',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'branch_id',
        'product_id',
        'user_id',
        'qty_before',
        'qty_change',
        'qty_after',
        'reason',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'qty_before' => 'integer',
            'qty_change' => 'integer',
            'qty_after' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst((string) $this->reason);
    }
}
