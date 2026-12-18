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
}
