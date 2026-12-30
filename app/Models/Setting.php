<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    /**
     * Zona waktu yang bisa dipilih di layar pengaturan.
     */
    public const TIMEZONES = [
        'Asia/Jakarta' => 'WIB (Jakarta)',
        'Asia/Makassar' => 'WITA (Makassar, Bali)',
        'Asia/Jayapura' => 'WIT (Jayapura)',
    ];

    /**
     * Kelipatan pembulatan total tunai yang bisa dipilih. 0 = tidak dibulatkan.
     */
    public const CASH_ROUNDINGS = [0, 100, 500, 1000];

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

        app()->forgetInstance('pos.timezone');
    }

    public static function storeName(): string
    {
        $name = static::get('store_name', config('app.name', 'POS'));

        return filled($name) ? $name : 'POS';
    }

    public static function timezone(): string
    {
        $chosen = (string) static::get('timezone', '');

        return isset(self::TIMEZONES[$chosen]) ? $chosen : (string) config('pos.timezone');
    }

    public static function defaultTaxRate(): float
    {
        return (float) (static::get('default_tax_rate', (string) config('pos.tax_rate', 0)) ?? 0);
    }

    /**
     * Kasir wajib membuka shift sebelum mencatat penjualan?
     */
    public static function requireShift(): bool
    {
        return static::get('require_shift', '0') === '1';
    }

    /**
     * Diskon manual terbanyak dari kasir, dalam persen subtotal. Admin tidak dibatasi.
     */
    public static function maxCashierDiscount(): int
    {
        return max(0, min(100, (int) static::get('max_cashier_discount', '100')));
    }

    /**
     * Total tunai dibulatkan ke bawah ke kelipatan ini. 0 = tidak dibulatkan.
     */
    public static function cashRounding(): int
    {
        $unit = (int) static::get('cash_rounding', '0');

        return in_array($unit, self::CASH_ROUNDINGS, true) ? $unit : 0;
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

    /**
     * Cetak langsung ke printer thermal (ESC/POS jaringan) aktif?
     */
    public static function printerEnabled(): bool
    {
        return static::get('printer_enabled', '0') === '1';
    }

    /**
     * Alamat IP / host printer thermal.
     */
    public static function printerHost(): string
    {
        return trim((string) static::get('printer_host', ''));
    }

    /**
     * Port printer thermal (default 9100).
     */
    public static function printerPort(): int
    {
        $port = (int) (static::get('printer_port', '9100') ?? 9100);

        return $port >= 1 && $port <= 65535 ? $port : 9100;
    }

    /**
     * Lebar kertas printer dalam mm: 58 atau 80.
     */
    public static function printerPaperWidth(): int
    {
        return static::get('printer_paper_width', '80') === '58' ? 58 : 80;
    }

    /**
     * Jumlah karakter per baris sesuai lebar kertas (58mm = 32, 80mm = 48).
     */
    public static function printerLineChars(): int
    {
        return static::printerPaperWidth() === 58 ? 32 : 48;
    }

    /**
     * Cetak tiket dapur otomatis saat tiket baru dibuat?
     */
    public static function printerAutoKitchen(): bool
    {
        return static::get('printer_auto_kitchen', '0') === '1';
    }
}
