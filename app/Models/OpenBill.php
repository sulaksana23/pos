<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BranchScope;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpenBill extends Model
{
    use BelongsToBranch;

    public const SOURCE_KASIR = 'kasir';

    public const SOURCE_QR = 'qr';

    protected $fillable = [
        'branch_id',
        'code',
        'order_type',
        'table_number',
        'customer_name',
        'customer_id',
        'note',
        'source',
        'user_id',
        'skip_kitchen_ticket',
    ];

    protected function casts(): array
    {
        return [
            'skip_kitchen_ticket' => 'boolean',
        ];
    }

    /**
     * Kode pesanan terbuka berikutnya untuk hari ini (OB-YYYYMMDD-0001).
     */
    public static function nextCode(): string
    {
        $prefix = 'OB-'.StoreClock::today()->format('Ymd').'-';

        $last = self::withoutGlobalScope(BranchScope::class)->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return HasMany<OpenBillItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OpenBillItem::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Pembayaran QRIS dari halaman meja yang sudah masuk tetapi belum menjadi penjualan.
     *
     * @return HasOne<QrisCharge, $this>
     */
    public function paidCharge(): HasOne
    {
        return $this->hasOne(QrisCharge::class)->where('status', QrisCharge::PAID)->whereNull('transaction_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orderTypeLabel(): string
    {
        return Transaction::ORDER_TYPES[$this->order_type] ?? ucfirst((string) $this->order_type);
    }

    /**
     * Label singkat untuk tampilan, mis. "Dine-in · Meja 5" atau "Takeaway".
     */
    public function label(): string
    {
        $parts = [$this->orderTypeLabel()];

        if ($this->order_type === 'dine_in' && filled($this->table_number)) {
            $parts[] = 'Meja '.$this->table_number;
        }

        if (filled($this->customer_name)) {
            $parts[] = $this->customer_name;
        }

        return implode(' · ', $parts);
    }

    public function total(): int
    {
        return (int) $this->items->sum(fn (OpenBillItem $item) => max(0, $item->price * $item->qty - $item->discount));
    }

    public function itemsCount(): int
    {
        return (int) $this->items->sum('qty');
    }

    /**
     * Bentuk data untuk layar kasir (JSON).
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $this->loadMissing(['items', 'customer', 'paidCharge']);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'order_type' => $this->order_type,
            'table_number' => $this->table_number,
            'customer_name' => $this->customer_name,
            'customer' => $this->customer?->toPayload(),
            'note' => $this->note,
            'label' => $this->label(),
            'source' => $this->source ?? self::SOURCE_KASIR,
            'qris_paid' => $this->paidCharge?->only(['id', 'amount']),
            'total' => $this->total(),
            'items_count' => $this->itemsCount(),
            'updated_at' => StoreClock::format($this->updated_at, 'd/m H:i'),
            'items' => $this->items->map(fn (OpenBillItem $item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'price' => $item->price,
                'qty' => $item->qty,
                'discount' => $item->discount,
                'note' => $item->note,
                'unit_id' => $item->unit_id,
                'unit_qty' => $item->unit_qty,
                'modifier_ids' => $item->modifierIds(),
                'modifiers' => $item->modifierSummary(),
            ])->values(),
        ];
    }
}
