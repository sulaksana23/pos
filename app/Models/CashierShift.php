<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu giliran kasir di laci. Angka ringkasannya baru diisi saat shift ditutup.
 */
class CashierShift extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'user_id',
        'opened_at',
        'closed_at',
        'closed_by',
        'opening_cash',
        'cash_sales',
        'cash_debt_payments',
        'cash_refunds',
        'cash_expenses',
        'cash_in',
        'cash_out',
        'expected_cash',
        'counted_cash',
        'difference',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'integer',
            'cash_sales' => 'integer',
            'cash_debt_payments' => 'integer',
            'cash_refunds' => 'integer',
            'cash_expenses' => 'integer',
            'cash_in' => 'integer',
            'cash_out' => 'integer',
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

    /**
     * @return HasMany<CashierShiftMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashierShiftMovement::class);
    }

    /**
     * Shift dari hari sebelumnya yang belum ditutup.
     */
    public static function staleFor(int $userId): ?self
    {
        $shift = static::openFor($userId);

        return $shift?->opened_at->lt(StoreClock::startOf(StoreClock::today())) ? $shift : null;
    }

    public static function openFor(int $userId): ?self
    {
        return static::query()->where('user_id', $userId)->whereNull('closed_at')->first();
    }
}
