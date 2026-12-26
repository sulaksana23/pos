<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashClosing extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'date',
        'user_id',
        'opening_cash',
        'cash_sales',
        'cash_debt_payments',
        'cash_refunds',
        'cash_expenses',
        'expected_cash',
        'counted_cash',
        'difference',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'opening_cash' => 'integer',
            'cash_sales' => 'integer',
            'cash_debt_payments' => 'integer',
            'cash_refunds' => 'integer',
            'cash_expenses' => 'integer',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
            'difference' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function differenceLabel(): string
    {
        if ($this->difference === 0) {
            return 'Sesuai';
        }

        return $this->difference > 0 ? 'Lebih' : 'Kurang';
    }
}
