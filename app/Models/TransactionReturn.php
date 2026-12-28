<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionReturn extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'transaction_id',
        'user_id',
        'reason',
        'gross_amount',
        'discount_share',
        'tax_share',
        'refund_total',
        'debt_reduction',
        'cost_total',
        'points_deducted',
        'points_restored',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'discount_share' => 'integer',
            'tax_share' => 'integer',
            'refund_total' => 'integer',
            'debt_reduction' => 'integer',
            'cost_total' => 'integer',
            'points_deducted' => 'integer',
            'points_restored' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TransactionReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TransactionReturnItem::class);
    }
}
