<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use BelongsToBranch;

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_VOID = 'voided';

    /** Kasbon: dibayar pelanggan di lain waktu. */
    public const PAYMENT_CREDIT = 'credit';

    /** Metode yang langsung menghasilkan uang. */
    public const PAYMENT_CHOICES = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'transfer' => 'Transfer',
        'card' => 'Kartu',
    ];

    /** Metode yang bisa dipilih saat checkout. */
    public const SALE_CHOICES = [
        ...self::PAYMENT_CHOICES,
        self::PAYMENT_CREDIT => 'Kasbon',
    ];

    /** Retur dari metode ini dibayar tunai, setelah memotong kasbon. */
    public const CASH_REFUND_METHODS = ['cash', 'mixed', self::PAYMENT_CREDIT];

    public const PAYMENT_METHODS = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'transfer' => 'Transfer',
        'card' => 'Kartu',
        self::PAYMENT_CREDIT => 'Kasbon',
        'mixed' => 'Gabungan',
    ];

    public const ORDER_TYPES = [
        'dine_in' => 'Dine-in',
        'takeaway' => 'Takeaway',
        'delivery' => 'Delivery',
    ];

    /**
     * Diskon untuk ditampilkan; pembulatan tunai punya barisnya sendiri.
     */
    public function shownDiscount(): int
    {
        return $this->discount - $this->rounding();
    }

    public function rounding(): int
    {
        return max(0, (int) $this->adjustment);
    }

    protected $fillable = [
        'branch_id',
        'receipt_no',
        'user_id',
        'subtotal',
        'discount',
        'adjustment',
        'tax_rate',
        'tax',
        'total',
        'cash',
        'change',
        'payment_method',
        'order_type',
        'table_number',
        'customer_name',
        'order_note',
        'exchange_of_transaction_id',
        'customer_id',
        'points_earned',
        'points_redeemed',
        'points_discount',
        'voucher_id',
        'voucher_code',
        'client_id',
        'voucher_discount',
        'status',
        'voided_at',
        'void_reason',
        'voided_by',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount' => 'integer',
            'adjustment' => 'integer',
            'points_earned' => 'integer',
            'points_redeemed' => 'integer',
            'points_discount' => 'integer',
            'voucher_discount' => 'integer',
            'tax_rate' => 'float',
            'tax' => 'integer',
            'total' => 'integer',
            'cash' => 'integer',
            'change' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function paymentMethodLabel(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst((string) $this->payment_method);
    }

    /**
     * Label baris pembayaran di struk.
     */
    public function paidLabel(): string
    {
        return match ($this->payment_method) {
            'cash' => 'Tunai',
            self::PAYMENT_CREDIT => 'Kasbon',
            default => 'Dibayar',
        };
    }

    public function orderTypeLabel(): string
    {
        return self::ORDER_TYPES[$this->order_type] ?? ucfirst((string) ($this->order_type ?: 'dine_in'));
    }

    /**
     * Label singkat untuk tampilan, mis. "Dine-in · Meja 5" atau "Takeaway".
     */
    public function orderLabel(): string
    {
        $parts = [$this->orderTypeLabel()];

        if (($this->order_type ?: 'dine_in') === 'dine_in' && filled($this->table_number)) {
            $parts[] = 'Meja '.$this->table_number;
        }

        if (filled($this->customer_name)) {
            $parts[] = $this->customer_name;
        }

        return implode(' · ', $parts);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function exchangeOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'exchange_of_transaction_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function exchanges(): HasMany
    {
        return $this->hasMany(self::class, 'exchange_of_transaction_id');
    }

    /**
     * @return HasMany<TransactionReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(TransactionReturn::class);
    }

    /**
     * @return HasMany<TransactionPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(TransactionPayment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TransactionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }
}
