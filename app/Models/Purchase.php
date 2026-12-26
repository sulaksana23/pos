<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BranchScope;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    use BelongsToBranch;

    public const STATUS_ORDERED = 'ordered';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_ORDERED => 'Dipesan',
        self::STATUS_RECEIVED => 'Diterima',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'branch_id',
        'code',
        'supplier_id',
        'user_id',
        'status',
        'ordered_at',
        'due_date',
        'received_at',
        'received_by',
        'total',
        'paid_amount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'date',
            'due_date' => 'date',
            'received_at' => 'datetime',
            'total' => 'integer',
            'paid_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * @return HasMany<PurchasePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Sisa hutang ke supplier.
     */
    public function outstanding(): int
    {
        return $this->status === self::STATUS_CANCELLED ? 0 : max(0, $this->total - $this->paid_amount);
    }

    public function isOverdue(): bool
    {
        return $this->outstanding() > 0 && $this->due_date !== null && $this->due_date->lt(StoreClock::today());
    }

    /**
     * Pembelian yang masih punya hutang (bukan dibatalkan).
     *
     * @param  Builder<Purchase>  $query
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', '!=', self::STATUS_CANCELLED)->whereColumn('paid_amount', '<', 'total');
    }

    public static function nextCode(): string
    {
        $prefix = 'PO-'.StoreClock::today()->format('Ymd').'-';

        $last = static::withoutGlobalScope(BranchScope::class)->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
