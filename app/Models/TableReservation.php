<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableReservation extends Model
{
    use BelongsToBranch;

    public const STATUS_BOOKED = 'booked';

    public const STATUS_SEATED = 'seated';

    public const STATUS_DONE = 'done';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_BOOKED => 'Dipesan',
        self::STATUS_SEATED => 'Duduk',
        self::STATUS_DONE => 'Selesai',
        self::STATUS_CANCELLED => 'Batal',
    ];

    /**
     * Lama satu slot reservasi (menit); dipakai untuk cek bentrok meja.
     */
    public const SLOT_MINUTES = 90;

    protected $fillable = [
        'branch_id',
        'dining_table_id',
        'table_number',
        'customer_name',
        'customer_phone',
        'party_size',
        'reserved_at',
        'note',
        'status',
        'seated_at',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'party_size' => 'integer',
            'reserved_at' => 'datetime',
            'seated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DiningTable, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_BOOKED, self::STATUS_SEATED]);
    }

    public function scopeOnDate(Builder $query, CarbonInterface $date): Builder
    {
        return $query->whereDate('reserved_at', $date->toDateString());
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function label(): string
    {
        return 'Meja '.$this->table_number.' · '.$this->customer_name;
    }

    /**
     * Ada reservasi aktif lain di meja & slot waktu yang beririsan?
     */
    public static function hasConflict(int $tableId, CarbonInterface $reservedAt, ?int $ignoreId = null): bool
    {
        $start = $reservedAt->copy()->subMinutes(self::SLOT_MINUTES);
        $end = $reservedAt->copy()->addMinutes(self::SLOT_MINUTES);

        return self::query()
            ->where('dining_table_id', $tableId)
            ->active()
            ->where('reserved_at', '>', $start)
            ->where('reserved_at', '<', $end)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }
}
