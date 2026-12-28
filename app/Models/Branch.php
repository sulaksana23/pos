<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu lokasi toko. Data yang kosong mengikuti Pengaturan.
 */
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * Cabang pertama, yang selalu ada.
     */
    public const MAIN = 1;

    /**
     * Restoran melayani meja; toko hanya punya kasir.
     */
    public const RESTAURANT = 'restaurant';

    public const RETAIL = 'retail';

    public const BUSINESS_TYPES = [
        self::RESTAURANT => 'Restoran / Kafe',
        self::RETAIL => 'Toko (retail)',
    ];

    protected $fillable = [
        'name',
        'address',
        'phone',
        'timezone',
        'printer_host',
        'is_active',
        'business_type',
    ];

    protected $attributes = ['business_type' => self::RESTAURANT];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Jadikan $id cabang yang dipakai sampai akhir permintaan ini.
     */
    public static function enter(int $id): void
    {
        app()->instance('pos.branch', $id);
        app()->forgetInstance('pos.timezone');
    }

    public static function currentId(): int
    {
        return app()->bound('pos.branch') ? (int) app('pos.branch') : self::MAIN;
    }

    public static function current(): self
    {
        return static::query()->findOrFail(static::currentId());
    }

    /**
     * Apakah cabang yang dibuka punya layanan meja (dine-in, dapur, reservasi, pesanan terbuka)?
     */
    public static function servesTables(): bool
    {
        return static::current()->business_type === self::RESTAURANT;
    }

    public function businessLabel(): string
    {
        return self::BUSINESS_TYPES[$this->business_type] ?? $this->business_type;
    }

    public static function hasSeveral(): bool
    {
        return static::query()->active()->count() > 1;
    }

    /**
     * Alamat di struk, diawali nama cabang bila cabangnya lebih dari satu.
     */
    public static function currentAddress(): string
    {
        $branch = static::current();
        $address = $branch->address ?? (string) Setting::get('store_address', '');

        return static::hasSeveral() ? implode(', ', array_filter([$branch->name, $address])) : $address;
    }

    public static function currentPhone(): string
    {
        return static::current()->phone ?? (string) Setting::get('store_phone', '');
    }

    public static function currentPrinterHost(): string
    {
        return static::current()->printer_host ?? Setting::printerHost();
    }

    public function localTimezone(): string
    {
        return $this->timezone ?? Setting::timezone();
    }
}
