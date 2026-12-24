<?php

namespace App\Models;

use App\Models\Concerns\HasModifierSnapshot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionItem extends Model
{
    use HasModifierSnapshot;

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
        'modifiers',
    ];

    protected function casts(): array
    {
        return [
            'modifiers' => 'array',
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
