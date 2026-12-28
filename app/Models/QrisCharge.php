<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Kode QRIS yang dibuat lewat Midtrans untuk satu penjualan.
 */
class QrisCharge extends Model
{
    use BelongsToBranch;

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    protected $fillable = [
        'order_id',
        'branch_id',
        'user_id',
        'amount',
        'status',
        'qr_string',
        'transaction_id',
        'open_bill_id',
    ];

    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /**
     * Ringkas `transaction_status` Midtrans menjadi yang perlu diketahui kasir.
     */
    public static function statusFromMidtrans(string $status): string
    {
        return match ($status) {
            'settlement', 'capture' => self::PAID,
            'expire', 'cancel', 'deny', 'failure' => self::FAILED,
            default => self::PENDING,
        };
    }
}
