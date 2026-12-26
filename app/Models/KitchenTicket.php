<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BranchScope;
use App\Observers\KitchenTicketObserver;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(KitchenTicketObserver::class)]
class KitchenTicket extends Model
{
    use BelongsToBranch;

    public const STATUS_PENDING = 'pending';

    public const STATUS_COOKING = 'cooking';

    public const STATUS_READY = 'ready';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_PENDING => 'Antri',
        self::STATUS_COOKING => 'Dimasak',
        self::STATUS_READY => 'Siap',
        self::STATUS_COMPLETED => 'Selesai',
    ];

    /**
     * Transisi status yang diizinkan: maju satu langkah, atau mundur satu
     * langkah untuk membatalkan salah klik. Status selesai bersifat final.
     */
    public const TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_COOKING],
        self::STATUS_COOKING => [self::STATUS_READY, self::STATUS_PENDING],
        self::STATUS_READY => [self::STATUS_COMPLETED, self::STATUS_COOKING],
        self::STATUS_COMPLETED => [],
    ];

    protected $fillable = [
        'branch_id',
        'ticket_no',
        'open_bill_id',
        'transaction_id',
        'order_type',
        'table_number',
        'customer_name',
        'note',
        'status',
        'user_id',
        'started_at',
        'ready_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Tiket yang masih dikerjakan dapur (belum selesai).
     */
    public function scopeActive($query)
    {
        return $query->where('status', '!=', self::STATUS_COMPLETED);
    }

    /**
     * Nomor tiket dapur berikutnya untuk hari ini (KT-YYYYMMDD-0001).
     */
    public static function nextTicketNo(): string
    {
        $prefix = 'KT-'.StoreClock::today()->format('Ymd').'-';

        $last = self::withoutGlobalScope(BranchScope::class)->where('ticket_no', 'like', $prefix.'%')
            ->pluck('ticket_no')
            ->map(fn (string $ticketNo) => (int) substr($ticketNo, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return HasMany<KitchenTicketItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(KitchenTicketItem::class);
    }

    /**
     * @return BelongsTo<OpenBill, $this>
     */
    public function openBill(): BelongsTo
    {
        return $this->belongsTo(OpenBill::class);
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function orderTypeLabel(): string
    {
        return Transaction::ORDER_TYPES[$this->order_type] ?? ucfirst((string) $this->order_type);
    }

    /**
     * Label singkat untuk tampilan, mis. "Dine-in · Meja 5 · Budi" atau "Takeaway".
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

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /**
     * Pindahkan tiket ke status baru dan catat waktunya.
     */
    public function transitionTo(string $status): bool
    {
        if (! $this->canTransitionTo($status)) {
            return false;
        }

        $timestamps = ['status' => $status];

        if ($status === self::STATUS_PENDING) {
            $timestamps['started_at'] = null;
            $timestamps['ready_at'] = null;
        } elseif ($status === self::STATUS_COOKING) {
            $timestamps['started_at'] = $this->started_at ?? now();
            $timestamps['ready_at'] = null;
        } elseif ($status === self::STATUS_READY) {
            $timestamps['started_at'] = $this->started_at ?? now();
            $timestamps['ready_at'] = now();
        } elseif ($status === self::STATUS_COMPLETED) {
            $timestamps['completed_at'] = now();
        }

        $this->update($timestamps);

        return true;
    }

    /**
     * Ringkasan tiket untuk polling halaman dapur.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'ticket_no' => $this->ticket_no,
            'status' => $this->status,
            'label' => $this->orderLabel(),
            'items_count' => (int) $this->items->sum('qty'),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
