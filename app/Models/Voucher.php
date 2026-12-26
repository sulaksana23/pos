<?php

namespace App\Models;

use App\Support\Money;
use App\Support\StoreClock;
use Database\Factories\VoucherFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    /** @use HasFactory<VoucherFactory> */
    use HasFactory;

    public const TYPE_NOMINAL = 'nominal';

    public const TYPE_PERCENT = 'percent';

    protected $fillable = [
        'code',
        'name',
        'type',
        'value',
        'min_spend',
        'max_discount',
        'starts_at',
        'ends_at',
        'usage_limit',
        'used_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'min_spend' => 'integer',
            'max_discount' => 'integer',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function valueLabel(): string
    {
        if ($this->type === self::TYPE_PERCENT) {
            return $this->value.'%'.($this->max_discount ? ' (maks '.Money::rupiah($this->max_discount).')' : '');
        }

        return Money::rupiah($this->value);
    }

    /**
     * Alasan voucher tidak bisa dipakai untuk belanja sebesar $spend, atau null bila bisa.
     */
    public function unavailableReason(int $spend): ?string
    {
        if (! $this->is_active) {
            return 'Voucher tidak aktif.';
        }

        if ($this->starts_at && StoreClock::today()->lt($this->starts_at)) {
            return 'Voucher belum berlaku (mulai '.$this->starts_at->format('d/m/Y').').';
        }

        if ($this->ends_at && StoreClock::today()->gt($this->ends_at)) {
            return 'Voucher sudah kedaluwarsa.';
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return 'Kuota voucher sudah habis.';
        }

        if ($spend < $this->min_spend) {
            return 'Minimal belanja '.Money::rupiah($this->min_spend).' untuk voucher ini.';
        }

        return null;
    }

    /**
     * Besar potongan untuk belanja sebesar $spend (tidak melebihi belanja).
     */
    public function discountFor(int $spend): int
    {
        $amount = $this->type === self::TYPE_PERCENT
            ? (int) round($spend * min($this->value, 100) / 100)
            : $this->value;

        if ($this->type === self::TYPE_PERCENT && $this->max_discount) {
            $amount = min($amount, $this->max_discount);
        }

        return max(0, min($spend, $amount));
    }
}
