<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionItem extends Model
{
    protected $fillable = [
        'transaction_id',
        'product_id',
        'product_name',
        'product_category',
        'price',
        'cost',
        'qty',
        'subtotal',
        'discount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost' => 'integer',
            'qty' => 'integer',
            'subtotal' => 'integer',
            'discount' => 'integer',
        ];
    }

    /**
     * Subtotal bersih baris setelah diskon item.
     */
    public function netSubtotal(): int
    {
        return max(0, $this->subtotal - $this->discount);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(TransactionReturnItem::class);
    }
}
