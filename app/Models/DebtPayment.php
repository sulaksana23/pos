<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pembayaran kasbon oleh pelanggan.
 */
class DebtPayment extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'customer_id',
        'user_id',
        'method',
        'amount',
        'debt_after',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'debt_after' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function methodLabel(): string
    {
        return Transaction::PAYMENT_METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}
