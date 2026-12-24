<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        try {
            $value = static::query()->where('key', $key)->value('value');
        } catch (\Throwable) {
            return $default;
        }

        return $value ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function storeName(): string
    {
        $name = static::get('store_name', config('app.name', 'POS'));

        return filled($name) ? $name : 'POS';
    }

    public static function defaultTaxRate(): float
    {
        return (float) (static::get('default_tax_rate', (string) config('pos.tax_rate', 0)) ?? 0);
    }

    /**
     * Belanja (Rp, setelah diskon & sebelum pajak) untuk mendapat 1 poin. 0 = poin nonaktif.
     */
    public static function loyaltyEarnPer(): int
    {
        return max(0, (int) (static::get('loyalty_earn_per', '0') ?? 0));
    }

    /**
     * Nilai potongan (Rp) untuk setiap 1 poin yang ditukar. 0 = penukaran nonaktif.
     */
    public static function loyaltyPointValue(): int
    {
        return max(0, (int) (static::get('loyalty_point_value', '0') ?? 0));
    }
}
