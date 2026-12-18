<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionReturn extends Model
{
    protected $fillable = [
        'transaction_id',
        'user_id',
        'reason',
        'gross_amount',
        'discount_share',
        'tax_share',
        'refund_total',
        'cost_total',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'discount_share' => 'integer',
            'tax_share' => 'integer',
            'refund_total' => 'integer',
            'cost_total' => 'integer',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionReturnItem::class);
    }
}
