<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasDailyCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kedatangan barang untuk sebuah PO (goods received note).
 */
class PurchaseReceipt extends Model
{
    use BelongsToBranch, HasDailyCode;

    private const CODE_PREFIX = 'GRN';

    protected $fillable = [
        'branch_id',
        'purchase_id',
        'code',
        'user_id',
        'note',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PurchaseReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class)->orderBy('id');
    }
}
