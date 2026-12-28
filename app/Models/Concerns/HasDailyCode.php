<?php

namespace App\Models\Concerns;

use App\Support\StoreClock;

/**
 * Kode berurutan per hari toko seperti PO-20261224-0001, dihitung dari semua cabang.
 */
trait HasDailyCode
{
    public static function nextCode(): string
    {
        $prefix = self::CODE_PREFIX.'-'.StoreClock::today()->format('Ymd').'-';

        $last = static::withoutGlobalScope(BranchScope::class)->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
