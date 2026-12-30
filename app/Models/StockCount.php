<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stok opname satu cabang: dihitung tanpa melihat angka sistem, lalu disetujui admin.
 */
class StockCount extends Model
{
    use BelongsToBranch;

    public const COUNTING = 'counting';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::COUNTING => 'Sedang dihitung',
        self::SUBMITTED => 'Menunggu persetujuan',
        self::APPROVED => 'Disetujui',
        self::CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = ['branch_id', 'user_id', 'status', 'note', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StockCountItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->whereIn('status', [self::COUNTING, self::SUBMITTED]);
    }

    public function isUnfinished(): bool
    {
        return in_array($this->status, [self::COUNTING, self::SUBMITTED], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
