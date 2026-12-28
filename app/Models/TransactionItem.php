<?php

namespace App\Models;

use App\Models\Concerns\HasModifierSnapshot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<int, array{id: int, group: string, name: string, price: int}>|null $modifiers Snapshot varian/modifier yang dipilih (kolom JSON).
 */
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
        'promotion',
        'unit_qty',
    ];

    protected $attributes = ['unit_qty' => 1];

    protected function casts(): array
    {
        return [
            'modifiers' => 'array',
            'price' => 'integer',
            'cost' => 'integer',
            'qty' => 'integer',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'unit_qty' => 'integer',
        ];
    }

    /**
     * Subtotal bersih baris setelah diskon item.
     */
    public function netSubtotal(): int
    {
        return max(0, $this->subtotal - $this->discount);
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @return HasMany<TransactionReturnItem, $this>
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(TransactionReturnItem::class);
    }
}
