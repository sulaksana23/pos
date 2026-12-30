<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id',
        'product_id',
        'product_name',
        'qty',
        'cost',
        'subtotal',
        'expires_at',
        'received_qty',
        'returned_qty',
        'unit_id',
        'unit_name',
        'unit_qty',
    ];

    protected $attributes = ['received_qty' => 0, 'returned_qty' => 0, 'unit_qty' => 1];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'cost' => 'integer',
            'subtotal' => 'integer',
            'expires_at' => 'date',
            'received_qty' => 'integer',
            'returned_qty' => 'integer',
            'unit_qty' => 'integer',
        ];
    }

    /**
     * Nilai $qty biji dari baris ini, dibaca dari subtotal karena harga satu pak jarang habis dibagi isinya.
     */
    public function valueOf(int $qty): int
    {
        return $this->qty === 0 ? 0 : intdiv($this->subtotal * $qty + intdiv($this->qty, 2), $this->qty);
    }

    /**
     * Harga satu pak, atau satu biji bila dibeli per biji.
     */
    public function unitCost(): int
    {
        return $this->qty === 0 ? $this->cost * $this->unit_qty : $this->valueOf($this->unit_qty);
    }

    /**
     * Jumlah seperti dibaca orang, mis. "2 Dus (80)".
     */
    public function qtyLabel(int $qty): string
    {
        return $this->unit_name !== null && $qty > 0 && $qty % $this->unit_qty === 0
            ? intdiv($qty, $this->unit_qty)." {$this->unit_name} (".Money::number($qty).')'
            : Money::number($qty);
    }

    /**
     * Sudah dipesan tetapi belum datang.
     */
    public function outstandingQty(): int
    {
        return max(0, $this->qty - $this->received_qty);
    }

    /**
     * Sudah datang dan belum dikembalikan.
     */
    public function returnableQty(): int
    {
        return max(0, $this->received_qty - $this->returned_qty);
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
