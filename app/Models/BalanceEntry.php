<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Isian neraca yang tidak berasal dari transaksi, misalnya saldo awal bank, kulkas, atau pinjaman.
 */
class BalanceEntry extends Model
{
    use BelongsToBranch;

    public const CASH = 'cash';

    public const ASSET = 'asset';

    public const LIABILITY = 'liability';

    public const TAX_PAID = 'tax_paid';

    public const KINDS = [
        self::CASH => 'Saldo kas & bank',
        self::ASSET => 'Aset tetap',
        self::LIABILITY => 'Utang lain',
        self::TAX_PAID => 'Setoran PPN',
    ];

    protected $fillable = ['branch_id', 'user_id', 'kind', 'name', 'amount', 'date'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'date' => 'date'];
    }
}
