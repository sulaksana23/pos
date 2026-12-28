<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class DiningTable extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'number',
        'capacity',
        'is_active',
        'public_token',
        'uuid',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DiningTable $table): void {
            $table->public_token ??= Str::random(32);
            $table->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * Alamat halaman meja memakai UUID, supaya nomor urutnya tidak bisa ditebak.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Pesanan terbuka yang sedang memakai nomor meja ini.
     *
     * @return HasMany<OpenBill, $this>
     */
    public function openBills(): HasMany
    {
        return $this->hasMany(OpenBill::class, 'table_number', 'number');
    }

    /**
     * Reservasi meja yang tercatat untuk meja ini.
     *
     * @return HasMany<TableReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(TableReservation::class, 'dining_table_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function label(): string
    {
        return 'Meja '.$this->number;
    }

    /**
     * URL relatif halaman pesan mandiri pelanggan untuk meja ini.
     */
    public function orderPath(): string
    {
        return route('self-order.show', $this->public_token, false);
    }
}
