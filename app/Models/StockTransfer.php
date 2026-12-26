<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang yang dikirim dari satu cabang ke cabang lain.
 *
 * @property int $from_branch_id
 * @property int $to_branch_id
 */
class StockTransfer extends Model
{
    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['from_branch_id', 'to_branch_id', 'user_id', 'status', 'received_by', 'received_at', 'note'];

    protected function casts(): array
    {
        return ['from_branch_id' => 'integer', 'to_branch_id' => 'integer', 'received_at' => 'datetime'];
    }

    public function isOnTheWay(): bool
    {
        return $this->status === self::SENT;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeOnTheWay(Builder $query): void
    {
        $query->where('status', self::SENT);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StockTransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }
}
