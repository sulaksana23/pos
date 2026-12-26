<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use BelongsToBranch;

    public const CATEGORIES = [
        'listrik' => 'Listrik',
        'sewa' => 'Sewa tempat',
        'gaji' => 'Gaji karyawan',
        'bahan' => 'Bahan baku',
        'transport' => 'Transportasi',
        'perlengkapan' => 'Perlengkapan',
        'lainnya' => 'Lainnya',
    ];

    public const PAYMENT_METHODS = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'transfer' => 'Transfer',
        'card' => 'Kartu',
    ];

    protected $fillable = [
        'branch_id',
        'date',
        'category',
        'description',
        'amount',
        'payment_method',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function methodLabel(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst((string) $this->payment_method);
    }

    public function isCash(): bool
    {
        return $this->payment_method === 'cash';
    }
}
