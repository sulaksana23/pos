<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uang yang masuk atau keluar laci selain dari penjualan.
 */
class CashierShiftMovement extends Model
{
    public const DIRECTIONS = [
        'out' => 'Keluar',
        'in' => 'Masuk',
    ];

    protected $fillable = [
        'cashier_shift_id',
        'user_id',
        'direction',
        'amount',
        'note',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
