<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasDailyCode;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    use BelongsToBranch, HasDailyCode;

    private const CODE_PREFIX = 'PO';

    public const STATUS_ORDERED = 'ordered';

    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_ORDERED => 'Dipesan',
        self::STATUS_PARTIALLY_RECEIVED => 'Diterima sebagian',
        self::STATUS_RECEIVED => 'Diterima',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /**
     * Status yang masih menunggu barang dari supplier.
     */
    public const AWAITING = [self::STATUS_ORDERED, self::STATUS_PARTIALLY_RECEIVED];

    protected $fillable = [
        'branch_id',
        'code',
        'supplier_id',
        'user_id',
        'status',
        'ordered_at',
        'due_date',
        'not_after',
        'received_at',
        'received_by',
        'total',
        'paid_amount',
        'returned_total',
        'note',
    ];

    protected $attributes = ['paid_amount' => 0, 'returned_total' => 0];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'date',
            'due_date' => 'date',
            'not_after' => 'date',
            'received_at' => 'datetime',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'returned_total' => 'integer',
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

    /**
     * @return HasMany<PurchaseReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class)->orderBy('id');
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
        return max(0, $this->payable() - $this->paid_amount);
    }

    /**
     * Yang harus dibayar ke supplier setelah dikurangi barang retur; PO batal tidak ditagih.
     */
    public function payable(): int
    {
        return $this->status === self::STATUS_CANCELLED ? 0 : max(0, $this->total - $this->returned_total);
    }

    /**
     * Uang yang masih harus dikembalikan supplier.
     */
    public function overpaid(): int
    {
        return max(0, $this->paid_amount - $this->payable());
    }

    public function awaitsGoods(): bool
    {
        return in_array($this->status, self::AWAITING, true);
    }

    /**
     * Batas terima sudah lewat padahal barangnya belum lengkap.
     */
    public function isPastNotAfter(): bool
    {
        return $this->awaitsGoods() && $this->not_after !== null && $this->not_after->lt(StoreClock::today());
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
        $query->where('status', '!=', self::STATUS_CANCELLED)
            ->whereRaw('paid_amount < total - returned_total');
    }
}
