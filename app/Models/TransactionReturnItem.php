<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionReturnItem extends Model
{
    protected $fillable = [
        'transaction_return_id',
        'transaction_item_id',
        'product_id',
        'product_name',
        'price',
        'cost',
        'qty',
        'subtotal',
        'discount_share',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost' => 'integer',
            'qty' => 'integer',
            'subtotal' => 'integer',
            'discount_share' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TransactionReturn, $this>
     */
    public function transactionReturn(): BelongsTo
    {
        return $this->belongsTo(TransactionReturn::class, 'transaction_return_id');
    }

    /**
     * @return BelongsTo<TransactionItem, $this>
     */
    public function transactionItem(): BelongsTo
    {
        return $this->belongsTo(TransactionItem::class);
    }
}
