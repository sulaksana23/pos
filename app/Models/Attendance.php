<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu kali kerja: absen masuk di sebuah cabang sampai absen pulang.
 *
 * @property int $user_id
 * @property int $branch_id
 * @property Carbon $clock_in_at
 * @property ?Carbon $clock_out_at
 */
class Attendance extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'user_id', 'clock_in_at', 'clock_out_at'];

    protected function casts(): array
    {
        return ['clock_in_at' => 'datetime', 'clock_out_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Absensi yang masih berjalan, di cabang mana pun.
     */
    public static function openFor(int $userId): ?self
    {
        return static::withoutGlobalScope(BranchScope::class)
            ->where('user_id', $userId)
            ->whereNull('clock_out_at')
            ->first();
    }

    /**
     * Absen masuk di cabang ini, kecuali orangnya memang sudah absen.
     */
    public static function clockIn(int $userId): self
    {
        if ($open = static::openFor($userId)) {
            return $open;
        }

        try {
            return DB::transaction(fn () => static::create(['user_id' => $userId, 'clock_in_at' => now()]));
        } catch (UniqueConstraintViolationException $exception) {
            // Ditekan dua kali bersamaan: pakai yang sudah tersimpan.
            return static::openFor($userId) ?? throw $exception;
        }
    }

    /**
     * Lama kerja dalam menit, sampai sekarang bila belum pulang.
     */
    public function minutes(): int
    {
        return (int) max(0, $this->clock_in_at->diffInMinutes($this->clock_out_at ?? now()));
    }

    public static function hours(int $minutes): string
    {
        return intdiv($minutes, 60).' j '.($minutes % 60).' m';
    }
}
