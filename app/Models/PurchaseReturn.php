<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasDailyCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang yang dikembalikan ke supplier (return to vendor).
 */
class PurchaseReturn extends Model
{
    use BelongsToBranch, HasDailyCode;

    private const CODE_PREFIX = 'RTV';

    public const REASONS = [
        'damaged' => 'Rusak / cacat',
        'expired' => 'Kedaluwarsa',
        'wrong_item' => 'Salah kirim',
        'excess' => 'Kelebihan kirim',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'branch_id',
        'purchase_id',
        'code',
        'user_id',
        'reason',
        'note',
        'total',
    ];

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PurchaseReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class)->orderBy('id');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
