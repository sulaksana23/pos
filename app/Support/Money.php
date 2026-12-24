<?php

namespace App\Support;

/**
 * Format angka & rupiah gaya Indonesia (pemisah ribuan titik).
 */
final class Money
{
    /**
     * mis. 15000 → "15.000".
     */
    public static function number(int|float|string|null $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }

    /**
     * mis. 15000 → "Rp 15.000".
     */
    public static function rupiah(int|float|string|null $value): string
    {
        return 'Rp '.self::number($value);
    }
}
